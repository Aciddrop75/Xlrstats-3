<?php
declare(strict_types=1);

namespace App\View\Helper;

use App\Service\BrandingService;
use Cake\View\Helper;

/**
 * The site logos: the picture an administrator uploaded in Dashboard > Options > Website Options, or the standard
 * XLRstats logo when there is none.
 *
 * @property \Cake\View\Helper\HtmlHelper $Html
 * @property \Cake\View\Helper\UrlHelper $Url
 */
class BrandingHelper extends Helper
{
    protected array $helpers = ['Html', 'Url'];

    /**
     * The main logo as an img tag (the link around it is up to the template).
     *
     * @param array<string, mixed> $attributes Attributes of the img tag
     * @return string
     */
    public function logo(array $attributes = []): string
    {
        return $this->image('logo', 'logo.png', $attributes);
    }

    /**
     * The small logo of the Dashboard bar as an img tag.
     *
     * @param array<string, mixed> $attributes Attributes of the img tag
     * @return string
     */
    public function adminLogo(array $attributes = []): string
    {
        return $this->image('admin', '/dashboard-assets/img/admin-logo.png', $attributes);
    }

    /**
     * Attributes of the logo element of a theme that draws the logo as a CSS background (the dark themes): the
     * standard or the custom logo as an inline background image.
     *
     * @return string For example ' class="logo logo-custom" style="background-image:url(...)"' (with the leading space)
     */
    public function backgroundStyle(): string
    {
        $path = BrandingService::webPath('logo');
        if ($path === null) {
            // The theme CSS names the picture with a relative address that points above the application folder
            // when the site is installed in a sub folder (https://host/xlrstats/), so the address is given here.
            return ' class="logo" style="background-image:url(' . h($this->Url->image('logo.png')) . ')"';
        }

        return ' class="logo logo-custom" style="background-image:url(' . h($this->Url->build($path)) . ')"';
    }

    /**
     * @param string $kind logo or admin
     * @param string $default Standard image (Html->image path)
     * @param array<string, mixed> $attributes Attributes of the img tag
     * @return string
     */
    private function image(string $kind, string $default, array $attributes): string
    {
        $path = BrandingService::webPath($kind);
        if ($path === null) {
            return $this->Html->image($default, $attributes);
        }
        $attributes['class'] = trim('brand-custom ' . ($attributes['class'] ?? ''));

        return $this->Html->image($path, $attributes);
    }
}
