<?php
declare(strict_types=1);

namespace App\View\Helper;

use Cake\View\Helper;

/**
 * The few Twitter Bootstrap (2.x) view functions XLRstats uses: flash messages, alerts and page headers.
 *
 * @property \Cake\View\Helper\HtmlHelper $Html
 */
class TwitterBootstrapHelper extends Helper
{
    protected array $helpers = ['Html'];

    /**
     * @param string $content HTML content
     * @param array<string, mixed> $options style (info, success, error, warning), closable
     * @return string
     */
    public function alert(string $content, array $options = []): string
    {
        $close = !empty($options['closable']) ? '<a class="close" data-dismiss="alert">&times;</a>' : '';
        $style = (string)($options['style'] ?? 'warning');
        if ($style === 'flash') {
            $style = 'warning';
        }
        if (strtolower($style) === 'auth') {
            $style = 'error';
        }
        $class = in_array($style, ['info', 'success', 'error', 'warning'], true)
            ? 'alert alert-' . $style
            : 'alert alert-warning ' . h($style);

        return $this->Html->tag('div', $close . $content, ['class' => $class]);
    }

    /**
     * Render and clear the flash messages stored with FlashComponent for the given keys.
     *
     * @param array<string, mixed> $options keys, closable, auth
     * @return string
     */
    public function flashes(array $options = []): string
    {
        $keys = $options['keys'] ?? ['info', 'success', 'error', 'warning', 'flash'];
        if (!empty($options['auth'])) {
            $keys[] = 'auth';
        }
        $session = $this->getView()->getRequest()->getSession();
        $out = '';
        foreach ($keys as $key) {
            $messages = $session->consume('Flash.' . $key);
            foreach ((array)$messages as $message) {
                $text = (string)($message['message'] ?? '');
                if (($message['params']['escape'] ?? true) !== false) {
                    $text = h($text);
                }
                $out .= $this->alert($text, ['style' => $key, 'closable' => !empty($options['closable'])]);
            }
        }

        return $out;
    }

    /**
     * @param string $title Title
     * @return string
     */
    public function page_header(string $title): string
    {
        return $this->Html->tag('div', '<h1>' . $title . '</h1>', ['class' => 'page-header']);
    }
}
