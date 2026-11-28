<?php
declare(strict_types=1);

namespace App\Service;

use Psr\Http\Message\UploadedFileInterface;
use Throwable;

/**
 * The logos of the site, so every site owner can brand it without editing a file.
 *
 *  - "logo": the logo on the public pages, the installer and the login pages (shown up to 308 x 62 pixels, a wider
 *    picture is scaled down; keep a 4x version, 1232 x 248, for sharp screens).
 *  - "admin": the small logo in the bar at the top of the Dashboard (fills its 193 x 40 pixel box, no frame).
 *
 * An uploaded picture is checked, scaled down when it is huge and saved again as a PNG file in webroot/img/branding/
 * (so nothing the visitor receives is the original upload: scripts or odd metadata cannot survive that). When no file
 * is there, the standard XLRstats logos (webroot/img/logo.png and webroot/dashboard-assets/img/admin-logo.png) are used.
 * Upgrades keep the folder webroot/img/branding/.
 */
class BrandingService
{
    public const KINDS = [
        'logo' => ['label' => 'Main logo', 'max' => [1600, 400]],
        'admin' => ['label' => 'Dashboard logo', 'max' => [772, 160]],
    ];

    public const MAX_BYTES = 2097152; // 2 MB
    private const MAX_PIXELS = 12000000; // checked before the picture is decoded
    private const MIN_SIDE = 16;

    /**
     * @return string Folder with the uploaded logos (no trailing slash)
     */
    public static function dir(): string
    {
        return rtrim(WWW_ROOT, '/\\') . DIRECTORY_SEPARATOR . 'img' . DIRECTORY_SEPARATOR . 'branding';
    }

    /**
     * @param string $kind logo or admin
     * @return string
     */
    public static function path(string $kind): string
    {
        return self::dir() . DIRECTORY_SEPARATOR . ($kind === 'admin' ? 'admin-logo.png' : 'logo.png');
    }

    /**
     * @param string $kind logo or admin
     * @return bool A custom logo has been uploaded
     */
    public static function has(string $kind): bool
    {
        return isset(self::KINDS[$kind]) && is_file(self::path($kind));
    }

    /**
     * Web path (below webroot, with a version so browsers fetch a changed logo) of a custom logo.
     *
     * @param string $kind logo or admin
     * @return string|null null = no custom logo
     */
    public static function webPath(string $kind): ?string
    {
        if (!self::has($kind)) {
            return null;
        }

        return '/img/branding/' . basename(self::path($kind)) . '?v=' . (int)@filemtime(self::path($kind));
    }

    /**
     * @param string $kind logo or admin
     * @return array{width: int, height: int, bytes: int}|null
     */
    public static function info(string $kind): ?array
    {
        if (!self::has($kind)) {
            return null;
        }
        $size = @getimagesize(self::path($kind));

        return ['width' => (int)($size[0] ?? 0), 'height' => (int)($size[1] ?? 0), 'bytes' => (int)@filesize(self::path($kind))];
    }

    /**
     * Check, scale down and save an uploaded picture.
     *
     * @param string $kind logo or admin
     * @param \Psr\Http\Message\UploadedFileInterface|mixed $file The uploaded file
     * @return string|null Problem, null when saved
     */
    public static function save(string $kind, mixed $file): ?string
    {
        if (!isset(self::KINDS[$kind])) {
            return __('Unknown logo.');
        }
        if (!extension_loaded('gd')) {
            return __('The PHP extension "gd" is needed to prepare the picture. See INSTALL.md.');
        }
        if (!$file instanceof UploadedFileInterface) {
            return __('Choose a picture file first.');
        }
        $error = $file->getError();
        if ($error === UPLOAD_ERR_NO_FILE) {
            return __('Choose a picture file first.');
        }
        if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE || (int)$file->getSize() > self::MAX_BYTES) {
            return __('The picture is too large (at most 2 MB; a logo is normally far smaller).');
        }
        if ($error !== UPLOAD_ERR_OK) {
            return __('The upload failed (code {0}). Try again.', $error);
        }
        try {
            $raw = (string)$file->getStream()->getContents();
        } catch (Throwable) {
            return __('The uploaded file could not be read.');
        }
        if ($raw === '' || strlen($raw) > self::MAX_BYTES) {
            return __('The picture is too large (at most 2 MB; a logo is normally far smaller).');
        }
        // the type is taken from the content, never from the name or the type the browser says
        $info = @getimagesizefromstring($raw);
        $types = [IMAGETYPE_PNG, IMAGETYPE_JPEG, IMAGETYPE_GIF, IMAGETYPE_WEBP];
        if ($info === false || !in_array($info[2], $types, true)) {
            return __('That is not a PNG, JPG, GIF or WebP picture. (SVG files are not accepted.)');
        }
        [$w, $h] = [(int)$info[0], (int)$info[1]];
        if ($w < self::MIN_SIDE || $h < self::MIN_SIDE) {
            return __('The picture is too small (at least {0} x {0} pixels).', self::MIN_SIDE);
        }
        if ($w * $h > self::MAX_PIXELS) {
            return __('The picture has too many pixels ({0} x {1}). A logo of about 1232 x 248 pixels is plenty.', $w, $h);
        }
        $image = @imagecreatefromstring($raw);
        if ($image === false) {
            return __('The picture is damaged and could not be opened.');
        }
        [$maxW, $maxH] = self::KINDS[$kind]['max'];
        $scale = min(1.0, $maxW / $w, $maxH / $h);
        $tw = max(1, (int)round($w * $scale));
        $th = max(1, (int)round($h * $scale));
        $out = imagecreatetruecolor($tw, $th);
        imagealphablending($out, false);
        imagesavealpha($out, true);
        imagefill($out, 0, 0, (int)imagecolorallocatealpha($out, 0, 0, 0, 127));
        imagecopyresampled($out, $image, 0, 0, 0, 0, $tw, $th, $w, $h);

        $dir = self::dir();
        if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
            return __('The folder {0} cannot be created. Make webroot/img writable for the web server user (see INSTALL.md, permissions).', 'webroot/img/branding');
        }
        $tmp = $dir . DIRECTORY_SEPARATOR . '.upload-' . bin2hex(random_bytes(4)) . '.tmp';
        if (!@imagepng($out, $tmp, 9)) {
            @unlink($tmp);

            return __('The folder {0} is not writable for the web server user (see INSTALL.md, permissions).', 'webroot/img/branding');
        }
        @chmod($tmp, 0644);
        $target = self::path($kind);
        if (!@rename($tmp, $target)) {
            // Windows cannot rename over an existing file in every case
            @unlink($target);
            if (!@rename($tmp, $target)) {
                @unlink($tmp);

                return __('The logo could not be saved in {0}.', 'webroot/img/branding');
            }
        }

        return null;
    }

    /**
     * Go back to the standard logo.
     *
     * @param string $kind logo or admin
     * @return string|null Problem, null when done
     */
    public static function reset(string $kind): ?string
    {
        if (!isset(self::KINDS[$kind])) {
            return __('Unknown logo.');
        }
        if (self::has($kind) && !@unlink(self::path($kind))) {
            return __('The logo file could not be removed. Make webroot/img/branding writable for the web server user.');
        }

        return null;
    }
}
