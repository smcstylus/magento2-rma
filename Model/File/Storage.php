<?php
/**
 * SMCstylus_Rma – Private storage of message attachments.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-rma
 */

declare(strict_types=1);

namespace SMCstylus\Rma\Model\File;

use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\Exception\LocalizedException;

/**
 * var/smcstylus/rma/<request_id>/<32 hex>.<ext>, outside pub/: the web server never serves it, only the download
 * controllers read it. Every path is checked against a strict pattern and its real path must be that exact path
 * under the root (no symlink, no traversal). Directories 0750, files 0640; nothing is ever overwritten.
 */
class Storage
{
    private const PATH = '#^[1-9]\d{0,9}/[0-9a-f]{32}\.(jpg|png|pdf)$#';

    /** @var DirectoryList */
    private DirectoryList $directoryList;

    public function __construct(DirectoryList $directoryList)
    {
        $this->directoryList = $directoryList;
    }

    /**
     * @param int $requestId
     * @param string $ext jpg|png|pdf
     * @param string $content
     * @return string path relative to the root, as stored in smcstylus_rma_file.path
     * @throws LocalizedException
     */
    public function put(int $requestId, string $ext, string $content): string
    {
        $rel = $requestId . '/' . bin2hex(random_bytes(16)) . '.' . $ext;
        if (!preg_match(self::PATH, $rel)) {
            throw $this->unwritable();
        }
        $dir = $this->root() . '/' . $requestId;
        if (is_link($dir) || (!is_dir($dir) && !@mkdir($dir, 0750) && !is_dir($dir)) || realpath($dir) !== $dir) {
            throw $this->unwritable();
        }
        @chmod($dir, 0750);
        $target = $dir . '/' . basename($rel);
        $handle = @fopen($target, 'xb'); // fails when the name exists, also as a symlink
        if (!$handle) {
            throw $this->unwritable();
        }
        $written = fwrite($handle, $content);
        fclose($handle);
        if ($written !== strlen($content)) {
            @unlink($target);
            throw $this->unwritable();
        }
        @chmod($target, 0640);

        return $rel;
    }

    /**
     * @param string $rel
     * @return string the file content
     * @throws LocalizedException when the path is invalid, outside the root or missing
     */
    public function read(string $rel): string
    {
        $path = $this->existing($rel);
        $content = $path === null ? false : @file_get_contents($path);
        if ($content === false) {
            throw new LocalizedException(__('The file is missing.'));
        }

        return $content;
    }

    /**
     * @param string $rel
     * @return bool whether a file was removed
     */
    public function delete(string $rel): bool
    {
        try {
            $path = $this->existing($rel);
        } catch (LocalizedException $e) {
            return false;
        }

        return $path !== null && @unlink($path);
    }

    /**
     * Real path of the root, created on first use.
     *
     * @throws LocalizedException
     */
    public function root(): string
    {
        $base = $this->directoryList->getPath(DirectoryList::VAR_DIR) . '/smcstylus/rma';
        if (!is_dir($base) && !@mkdir($base, 0750, true) && !is_dir($base)) {
            throw $this->unwritable();
        }
        $real = realpath($base);
        if ($real === false) {
            throw $this->unwritable();
        }

        return $real;
    }

    /**
     * @return string|null absolute path, null when there is no such file
     * @throws LocalizedException when the path is malformed or resolves outside the root
     */
    private function existing(string $rel): ?string
    {
        if (!preg_match(self::PATH, $rel)) {
            throw new LocalizedException(__('The file is missing.'));
        }
        $path = $this->root() . '/' . $rel;
        if (!is_file($path)) {
            return null;
        }
        if (is_link($path) || realpath($path) !== $path) {
            throw new LocalizedException(__('The file is missing.'));
        }

        return $path;
    }

    private function unwritable(): LocalizedException
    {
        return new LocalizedException(__('The file could not be saved. Please try again later.'));
    }
}
