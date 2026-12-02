<?php
declare(strict_types=1);

namespace Mconnect\LogDbCleaner\Model\Target;

use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\Filesystem;
use Magento\Framework\Stdlib\DateTime\DateTime;
use Mconnect\LogDbCleaner\Model\Config;

/**
 * Rotates var/log/*.log files above max_mb into <name>-<Ymd-His>.log.gz and truncates them.
 * Deletes rotated .gz files (only names in that pattern) older than keep_days.
 * Only the top level of var/log is touched, not sub folders.
 */
class LogFiles implements TargetInterface
{
    private const CHUNK = 1048576;
    private const GZ_PATTERN = '/-(\d{8}-\d{6})(?:-\d+)?\.log\.gz$/';

    /**
     * @var Filesystem
     */
    private $filesystem;

    /**
     * @var Config
     */
    private $config;

    /**
     * @var DateTime
     */
    private $date;

    /**
     * @param Filesystem $filesystem
     * @param Config $config
     * @param DateTime $date
     */
    public function __construct(
        Filesystem $filesystem,
        Config $config,
        DateTime $date
    ) {
        $this->filesystem = $filesystem;
        $this->config = $config;
        $this->date = $date;
    }

    /**
     * @inheritDoc
     */
    public function getCode(): string
    {
        return 'log_files';
    }

    /**
     * @inheritDoc
     */
    public function getLabel(): string
    {
        return 'Log files (var/log/*.log)';
    }

    /**
     * @inheritDoc
     */
    public function preview(): array
    {
        $dir = $this->getLogDir();
        $problem = $this->checkAvailable($dir);
        if ($problem !== '') {
            return ['available' => false, 'count' => 0, 'size' => '-', 'note' => $problem];
        }
        $oversized = $this->findOversizedLogs($dir);
        $oldArchives = $this->findOldArchives($dir);
        $total = 0;
        foreach (array_merge($this->listFiles($dir, '*.log'), $this->listFiles($dir, '*.log.gz')) as $file) {
            $total += (int)filesize($file);
        }

        return [
            'available' => true,
            'count' => count($oversized) + count($oldArchives),
            'size' => $this->formatBytes($total),
            'note' => count($oversized) . ' file(s) over ' . $this->config->getLogMaxMb() . ' MB to rotate'
                . ($oversized ? ' (' . implode(', ', array_map('basename', $oversized)) . ')' : '')
                . ', ' . count($oldArchives) . ' archive(s) older than '
                . $this->config->getKeepDays($this->getCode()) . ' days to delete',
        ];
    }

    /**
     * @inheritDoc
     */
    public function execute(int $deadline): array
    {
        $dir = $this->getLogDir();
        $problem = $this->checkAvailable($dir);
        if ($problem !== '') {
            return ['available' => false, 'removed' => 0, 'finished' => true, 'note' => $problem];
        }
        $rotated = [];
        $deleted = 0;
        $errors = [];
        $finished = true;

        foreach ($this->findOversizedLogs($dir) as $file) {
            if (time() >= $deadline) {
                $finished = false;
                break;
            }
            $archive = $this->getArchiveName($dir, $file);
            if (!$this->compress($file, $archive)) {
                $errors[] = 'could not compress ' . basename($file);
                continue;
            }
            if (!$this->truncate($file)) {
                $errors[] = 'compressed but could not truncate ' . basename($file);
                continue;
            }
            $rotated[] = basename($file) . ' -> ' . basename($archive);
        }

        if ($finished) {
            foreach ($this->findOldArchives($dir) as $archive) {
                if (time() >= $deadline) {
                    $finished = false;
                    break;
                }
                if (@unlink($archive)) {
                    $deleted++;
                } else {
                    $errors[] = 'could not delete ' . basename($archive);
                }
            }
        }

        $note = 'rotated ' . count($rotated) . ($rotated ? ' (' . implode(', ', $rotated) . ')' : '')
            . ', deleted ' . $deleted . ' old archive(s)';
        if ($errors) {
            $note .= '; errors: ' . implode('; ', $errors);
        }

        return [
            'available' => true,
            'removed' => count($rotated) + $deleted,
            'finished' => $finished,
            'note' => $note,
        ];
    }

    /**
     * @return string Absolute path with trailing slash
     */
    private function getLogDir(): string
    {
        $path = $this->filesystem->getDirectoryRead(DirectoryList::LOG)->getAbsolutePath();
        return rtrim(str_replace('\\', '/', $path), '/') . '/';
    }

    /**
     * @param string $dir
     * @return string
     */
    private function checkAvailable(string $dir): string
    {
        if (!function_exists('gzopen')) {
            return 'PHP zlib extension is missing, skipped';
        }
        if (!is_dir($dir)) {
            return 'directory ' . $dir . ' does not exist, skipped';
        }
        return '';
    }

    /**
     * @param string $dir
     * @param string $pattern
     * @return string[]
     */
    private function listFiles(string $dir, string $pattern): array
    {
        $files = glob($dir . $pattern);
        if ($files === false) {
            return [];
        }
        return array_values(array_filter($files, 'is_file'));
    }

    /**
     * @param string $dir
     * @return string[]
     */
    private function findOversizedLogs(string $dir): array
    {
        clearstatcache();
        $limit = $this->config->getLogMaxMb() * 1048576;
        $result = [];
        foreach ($this->listFiles($dir, '*.log') as $file) {
            if ((int)filesize($file) > $limit) {
                $result[] = $file;
            }
        }
        return $result;
    }

    /**
     * Archives in our naming pattern whose timestamp is older than keep_days.
     *
     * @param string $dir
     * @return string[]
     */
    private function findOldArchives(string $dir): array
    {
        $cutoff = $this->date->gmtTimestamp() - $this->config->getKeepDays($this->getCode()) * 86400;
        $result = [];
        foreach ($this->listFiles($dir, '*.log.gz') as $file) {
            if (!preg_match(self::GZ_PATTERN, basename($file), $match)) {
                continue;
            }
            $stamp = \DateTime::createFromFormat('Ymd-His', $match[1], new \DateTimeZone('UTC'));
            if ($stamp !== false && $stamp->getTimestamp() < $cutoff) {
                $result[] = $file;
            }
        }
        return $result;
    }

    /**
     * @param string $dir
     * @param string $file
     * @return string
     */
    private function getArchiveName(string $dir, string $file): string
    {
        $base = $dir . basename($file, '.log') . '-' . $this->date->gmtDate('Ymd-His');
        $name = $base . '.log.gz';
        $i = 1;
        while (file_exists($name)) {
            $name = $base . '-' . $i . '.log.gz';
            $i++;
        }
        return $name;
    }

    /**
     * @param string $source
     * @param string $target
     * @return bool
     */
    private function compress(string $source, string $target): bool
    {
        $in = @fopen($source, 'rb');
        if ($in === false) {
            return false;
        }
        $out = @gzopen($target, 'wb6');
        if ($out === false) {
            fclose($in);
            return false;
        }
        $ok = true;
        while (!feof($in)) {
            $chunk = fread($in, self::CHUNK);
            if ($chunk === false) {
                $ok = false;
                break;
            }
            if ($chunk !== '' && gzwrite($out, $chunk) === false) {
                $ok = false;
                break;
            }
        }
        fclose($in);
        if (!gzclose($out)) {
            $ok = false;
        }
        if (!$ok) {
            @unlink($target);
        }
        return $ok;
    }

    /**
     * @param string $file
     * @return bool
     */
    private function truncate(string $file): bool
    {
        $handle = @fopen($file, 'r+');
        if ($handle === false) {
            return false;
        }
        $ok = ftruncate($handle, 0);
        fclose($handle);
        return $ok;
    }

    /**
     * @param int $bytes
     * @return string
     */
    private function formatBytes(int $bytes): string
    {
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $size = (float)$bytes;
        $i = 0;
        while ($size >= 1024 && $i < count($units) - 1) {
            $size /= 1024;
            $i++;
        }
        return round($size, 1) . ' ' . $units[$i];
    }
}
