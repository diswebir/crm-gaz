<?php

declare(strict_types=1);

namespace App\Core;

use App\Core\Exceptions\ValidationException;
use RuntimeException;

/**
 * Strict upload handler validating size, extension, real MIME type, and image dimensions.
 */
final class Upload
{
    /** @var callable(string): bool */
    private $isUploadedCheck;

    /** @param (callable(string): bool)|null $isUploadedCheck */
    public function __construct(?callable $isUploadedCheck = null)
    {
        $this->isUploadedCheck = $isUploadedCheck ?? static fn(string $path): bool => is_uploaded_file($path);
    }

    /**
     * Store a validated uploaded image/file under $targetDir with a randomized filename.
     *
     * @param array<string, mixed> $file Standard $_FILES entry
     * @param array<string, string[]> $allowedExtToMimes e.g. ['png' => ['image/png'], 'jpg' => ['image/jpeg']]
     * @return string Stored basename (e.g. "a1b2...f0.png")
     */
    public function store(
        array $file,
        string $targetDir,
        array $allowedExtToMimes,
        int $maxBytes,
        bool $mustBeImage = true,
        string $fieldName = 'file'
    ): string {
        $error = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($error !== UPLOAD_ERR_OK) {
            throw new ValidationException([$fieldName => [$this->uploadErrorMessage($error)]]);
        }

        $tmpName = (string) ($file['tmp_name'] ?? '');
        $origName = (string) ($file['name'] ?? '');
        $size = (int) ($file['size'] ?? 0);

        if ($tmpName === '' || !is_file($tmpName) || !($this->isUploadedCheck)($tmpName)) {
            throw new ValidationException([$fieldName => ['فایل آپلودشده معتبر نیست.']]);
        }

        $actualSize = filesize($tmpName);
        if ($actualSize === false || $actualSize <= 0 || $actualSize > $maxBytes || $size > $maxBytes) {
            $maxMb = round($maxBytes / 1048576, 2);
            throw new ValidationException([
                $fieldName => ['حجم فایل باید بین ۱ بایت تا ' . Digits::toPersian((string) $maxMb) . ' مگابایت باشد.'],
            ]);
        }

        $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
        if ($ext === '' || !array_key_exists($ext, $allowedExtToMimes)) {
            throw new ValidationException([$fieldName => ['پسوند فایل مجاز نیست.']]);
        }

        // Reject double extensions containing executable PHP/script names (e.g. shell.php.png)
        $baseLower = strtolower(pathinfo($origName, PATHINFO_FILENAME));
        if (preg_match('/\.(php\d?|phtml|phar|cgi|pl|py|sh|exe|svg|html?|js)$/i', $baseLower) === 1) {
            throw new ValidationException([$fieldName => ['نام فایل معتبر نیست.']]);
        }

        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $detectedMime = $finfo !== false ? (string) finfo_file($finfo, $tmpName) : '';
        if ($finfo !== false) {
            finfo_close($finfo);
        }

        $allowedMimes = $allowedExtToMimes[$ext];
        if (!in_array($detectedMime, $allowedMimes, true)) {
            throw new ValidationException([$fieldName => ['محتوای فایل با پسوند آن مطابقت ندارد.']]);
        }

        if ($mustBeImage && $ext !== 'ico') {
            $info = @getimagesize($tmpName);
            if ($info === false || ($info[0] ?? 0) <= 0 || ($info[1] ?? 0) <= 0) {
                throw new ValidationException([$fieldName => ['فایل ارسال‌شده یک تصویر معتبر نیست.']]);
            }
        }

        if (!is_dir($targetDir) && !@mkdir($targetDir, 0755, true)) {
            throw new RuntimeException('Unable to create upload directory.');
        }

        $filename = bin2hex(random_bytes(16)) . '.' . $ext;
        $destination = rtrim($targetDir, '/\\') . DIRECTORY_SEPARATOR . $filename;

        $moved = is_uploaded_file($tmpName)
            ? @move_uploaded_file($tmpName, $destination)
            : @copy($tmpName, $destination);

        if (!$moved) {
            throw new RuntimeException('Failed to persist uploaded file.');
        }

        @chmod($destination, 0644);
        return $filename;
    }

    public static function safeRemove(string $directory, ?string $filename): void
    {
        if ($filename === null || $filename === '' || preg_match('/^[a-f0-9]{32}\.[a-z0-9]{2,5}$/', $filename) !== 1) {
            return;
        }
        $path = rtrim($directory, '/\\') . DIRECTORY_SEPARATOR . $filename;
        if (is_file($path)) {
            @unlink($path);
        }
    }

    private function uploadErrorMessage(int $code): string
    {
        return match ($code) {
            UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'حجم فایل از حد مجاز سرور بیشتر است.',
            UPLOAD_ERR_PARTIAL => 'فایل به‌صورت ناقص آپلود شد.',
            UPLOAD_ERR_NO_FILE => 'هیچ فایلی انتخاب نشده است.',
            default => 'خطا در آپلود فایل رخ داد.',
        };
    }
}
