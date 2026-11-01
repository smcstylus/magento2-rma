<?php
/**
 * SMCstylus_Rma – Checks the files attached to a message and cleans the images.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-rma
 */

declare(strict_types=1);

namespace SMCstylus\Rma\Model\File;

use Magento\Framework\Exception\LocalizedException;
use SMCstylus\Rma\Model\Config;
use SMCstylus\Rma\Model\Statement;

/**
 * Extension, MIME type (finfo) and first bytes must all agree. Images are decoded and encoded again by GD in their
 * own format: what is stored is only the pixels (no EXIF, no appended data, no polyglot). PDFs cannot be cleaned,
 * so they are only ever served as downloads with nosniff. Nothing is written here; the caller stores the result.
 */
class Validator
{
    public const MIME = ['jpg' => 'image/jpeg', 'png' => 'image/png', 'pdf' => 'application/pdf'];
    public const EXTENSIONS = ['jpg', 'jpeg', 'png', 'pdf'];
    public const MAX_PIXELS = 40000000;
    private const MAGIC = ['jpg' => '/^\xFF\xD8\xFF/', 'png' => '/^\x89PNG\r\n\x1A\n/', 'pdf' => '/^%PDF-/'];

    /** @var Config */
    private Config $config;

    public function __construct(Config $config)
    {
        $this->config = $config;
    }

    /**
     * The files of one form field as a list, only real uploads of this request (is_uploaded_file).
     *
     * @param mixed $field Request::getFiles('files'): a list of {name, tmp_name, error, size} or PHP's column shape
     * @return array<int,array{name: string, tmp_name: string, error: int}>
     * @throws LocalizedException
     */
    public static function fromRequest($field): array
    {
        if (!is_array($field)) {
            return [];
        }
        if (isset($field['name']) && is_array($field['name'])) {
            $rows = [];
            foreach (array_keys($field['name']) as $i) {
                $rows[] = ['name' => $field['name'][$i] ?? '', 'tmp_name' => $field['tmp_name'][$i] ?? '', 'error' => $field['error'][$i] ?? UPLOAD_ERR_NO_FILE];
            }
            $field = $rows;
        } elseif (isset($field['name'])) {
            $field = [$field];
        }
        $out = [];
        foreach ($field as $row) {
            // nested names (files[a][b]) are not ours: skipped, never cast to "Array"
            if (!is_array($row) || !is_string($row['name'] ?? null) || !is_string($row['tmp_name'] ?? null) || is_array($row['error'] ?? null)) {
                continue;
            }
            $error = (int)($row['error'] ?? UPLOAD_ERR_NO_FILE);
            if ($error === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            $tmp = $row['tmp_name'];
            if ($error === UPLOAD_ERR_OK && !is_uploaded_file($tmp)) {
                throw new LocalizedException(__('A file could not be uploaded.'));
            }
            $out[] = ['name' => $row['name'], 'tmp_name' => $tmp, 'error' => $error];
        }

        return $out;
    }

    /**
     * All or nothing: one bad file refuses the whole message.
     *
     * @param array<int,array{name: string, tmp_name: string, error: int}> $uploads
     * @param string[] $only when not empty, the only extensions accepted (the return label is a PDF)
     * @return array<int,array{ext: string, mime: string, name: string, content: string}> ready to store
     * @throws LocalizedException
     */
    public function check(array $uploads, array $only = []): array
    {
        $max = $this->config->getMaxFiles();
        if (count($uploads) > $max) {
            throw new LocalizedException(__('You can attach at most %1 files to a message.', $max));
        }
        $bytes = $this->config->getMaxFileBytes();
        $out = [];
        foreach ($uploads as $upload) {
            $name = self::cleanName((string)($upload['name'] ?? ''));
            $error = (int)($upload['error'] ?? UPLOAD_ERR_OK);
            $tmp = (string)($upload['tmp_name'] ?? '');
            if (in_array($error, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)
                || ($error === UPLOAD_ERR_OK && is_file($tmp) && filesize($tmp) > $bytes)) {
                throw new LocalizedException(__('The file "%1" is larger than %2 MB.', $name, $bytes / 1048576));
            }
            if ($error !== UPLOAD_ERR_OK || !is_file($tmp) || !is_readable($tmp) || filesize($tmp) === 0) {
                throw new LocalizedException(__('The file "%1" could not be uploaded.', $name));
            }
            $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
            if (!in_array($ext, self::EXTENSIONS, true)) {
                throw new LocalizedException(__('The file "%1" is not accepted. Allowed: JPG, PNG, PDF.', $name));
            }
            if ($only && !in_array($ext, $only, true)) {
                throw new LocalizedException(__('The file "%1" is not accepted. Only a PDF file is allowed here.', $name));
            }
            $ext = $ext === 'jpeg' ? 'jpg' : $ext;
            $head = (string)file_get_contents($tmp, false, null, 0, 16);
            $mime = (string)(new \finfo(FILEINFO_MIME_TYPE))->file($tmp);
            if (!preg_match(self::MAGIC[$ext], $head) || $mime !== self::MIME[$ext]) {
                throw new LocalizedException(__('The file "%1" is not a real %2 file.', $name, strtoupper($ext)));
            }
            $content = $ext === 'pdf' ? (string)file_get_contents($tmp) : $this->reencode($tmp, $ext, $name);
            if (strlen($content) > $bytes) {
                // a heavily compressed upload can grow when it is encoded again
                throw new LocalizedException(__('The file "%1" is larger than %2 MB.', $name, $bytes / 1048576));
            }
            $out[] = ['ext' => $ext, 'mime' => self::MIME[$ext], 'name' => $name, 'content' => $content];
        }

        return $out;
    }

    /**
     * Decoded and encoded again in the same format; the pixel count is checked before decoding (memory).
     *
     * @throws LocalizedException
     */
    private function reencode(string $path, string $ext, string $name): string
    {
        $type = $ext === 'jpg' ? IMAGETYPE_JPEG : IMAGETYPE_PNG;
        $info = @getimagesize($path);
        if (!$info || $info[2] !== $type || $info[0] < 1 || $info[1] < 1) {
            throw new LocalizedException(__('The file "%1" is not a real %2 file.', $name, strtoupper($ext)));
        }
        if ($info[0] * $info[1] > self::MAX_PIXELS) {
            throw new LocalizedException(__('The image "%1" is too large (at most %2 megapixels).', $name, self::MAX_PIXELS / 1000000));
        }
        $image = $ext === 'jpg' ? @imagecreatefromjpeg($path) : @imagecreatefrompng($path);
        if (!$image) {
            throw new LocalizedException(__('The file "%1" is not a real %2 file.', $name, strtoupper($ext)));
        }
        if ($ext === 'jpg') {
            $image = self::orient($image, self::exifOrientation((string)file_get_contents($path, false, null, 0, 262144)));
        }
        ob_start();
        try {
            if ($ext === 'png') {
                imagesavealpha($image, true);
                $done = imagepng($image, null, 6);
            } else {
                $done = imagejpeg($image, null, 90);
            }
        } finally {
            $content = (string)ob_get_clean();
            imagedestroy($image);
        }
        if (!$done || $content === '') {
            throw new LocalizedException(__('The file "%1" could not be uploaded.', $name));
        }

        return $content;
    }

    /**
     * Turns the pixels the way the camera's EXIF Orientation says, since the re-encoded file has no EXIF left.
     *
     * @param \GdImage $image
     * @param int $orientation 1..8
     * @return \GdImage
     */
    private static function orient($image, int $orientation)
    {
        // 2,4 mirror; 3 half turn; 6 (8) quarter turn clockwise (anticlockwise); 5,7 quarter turn clockwise then mirror
        if (in_array($orientation, [3, 5, 6, 7, 8], true)) {
            $turned = imagerotate($image, [3 => 180, 5 => -90, 6 => -90, 7 => -90, 8 => 90][$orientation], 0);
            if ($turned) {
                imagedestroy($image);
                $image = $turned;
            }
        }
        if (in_array($orientation, [2, 4, 5, 7], true)) {
            imageflip($image, in_array($orientation, [2, 5], true) ? IMG_FLIP_HORIZONTAL : IMG_FLIP_VERTICAL);
        }

        return $image;
    }

    /**
     * EXIF Orientation (tag 0x0112 of IFD0) from the first APP1 "Exif" segment, read with bounds checks in both
     * byte orders. Anything missing or malformed is 1 (as shot); only the first 256 KB are looked at.
     *
     * @param string $jpeg the start of the file
     * @return int 1..8
     */
    public static function exifOrientation(string $jpeg): int
    {
        $len = strlen($jpeg);
        $pos = 2; // after SOI
        while ($pos + 4 <= $len && $jpeg[$pos] === "\xFF") {
            $marker = ord($jpeg[$pos + 1]);
            if ($marker === 0xDA || $marker === 0xD9) {
                break; // image data starts: no EXIF after this
            }
            $size = unpack('n', substr($jpeg, $pos + 2, 2))[1];
            if ($size < 2 || $pos + 2 + $size > $len) {
                break;
            }
            if ($marker === 0xE1 && $size >= 16 && substr($jpeg, $pos + 4, 6) === "Exif\0\0") {
                $tiff = substr($jpeg, $pos + 10, $size - 8);
                $le = substr($tiff, 0, 2) === 'II';
                if (!$le && substr($tiff, 0, 2) !== 'MM') {
                    return 1;
                }
                $u16 = static fn (int $o): ?int => $o + 2 <= strlen($tiff) ? unpack($le ? 'v' : 'n', substr($tiff, $o, 2))[1] : null;
                $u32 = static fn (int $o): ?int => $o + 4 <= strlen($tiff) ? unpack($le ? 'V' : 'N', substr($tiff, $o, 4))[1] : null;
                $ifd = $u32(4);
                $count = $ifd === null ? null : $u16($ifd);
                for ($i = 0; $count !== null && $i < min($count, 512); $i++) {
                    $entry = $ifd + 2 + 12 * $i;
                    if ($u16($entry) === 0x0112) {
                        $value = $u16($entry + 2) === 3 ? $u16($entry + 8) : null;
                        return $value !== null && $value >= 1 && $value <= 8 ? $value : 1;
                    }
                }
                return 1;
            }
            $pos += 2 + $size;
        }

        return 1;
    }

    /**
     * The uploader's file name, kept only for display: no path, no control or format characters (bidi), at most 120 characters.
     */
    public static function cleanName(string $name): string
    {
        $name = mb_check_encoding($name, 'UTF-8') ? $name : (string)mb_convert_encoding($name, 'UTF-8', 'ISO-8859-1');
        $name = basename(str_replace('\\', '/', $name));
        $name = trim(Statement::oneLine((string)preg_replace(['/[\/\\\\"<>]+/', '/\p{Cf}+/u'], '', $name)), ". \t");

        return $name === '' ? 'file' : mb_substr($name, -120);
    }
}
