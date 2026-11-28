<?php
declare(strict_types=1);

namespace App\View\Helper;

use Cake\View\Helper;

/**
 * Gravatar images.
 *
 * @property \Cake\View\Helper\HtmlHelper $Html
 */
class GravatarHelper extends Helper
{
    protected array $helpers = ['Html'];

    /**
     * @param string|null $email E-mail address
     * @param array<string, mixed> $options size (1-512), rating (g, pg, r, x) and default (image url or gravatar keyword)
     * @param array<string, mixed> $htmlOptions Attributes of the img tag
     * @return string
     */
    public function image(?string $email, array $options = [], array $htmlOptions = []): string
    {
        $size = isset($options['size']) && is_numeric($options['size']) && $options['size'] >= 1 && $options['size'] <= 512
            ? (int)$options['size'] : 80;
        $rating = isset($options['rating']) && in_array($options['rating'], ['g', 'pg', 'r', 'x'], true) ? $options['rating'] : 'pg';
        $default = (string)($options['default'] ?? 'mm');
        $query = ['s' => $size, 'r' => $rating];
        if ($default !== '') {
            $query['d'] = $default;
        }
        $hash = md5(strtolower(trim((string)$email)));

        return $this->Html->image('https://www.gravatar.com/avatar/' . $hash . '?' . http_build_query($query), $htmlOptions);
    }
}
