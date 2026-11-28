<?php
declare(strict_types=1);

namespace App\Service;

use Cake\Core\Configure;

/**
 * RSS / Atom feeds shown in the web front (news feed, development feed).
 */
class FeedService
{
    public const DEFAULT_FEED = 'http://forum.bigbrotherbot.net/website-news/?type=rss;action=.xml';

    /**
     * RSS feed: [feed info, items].
     *
     * @param string $feedId Key in globals.feed, empty for the default B3 news feed
     * @return array{0: array<string, mixed>, 1: array<int, array<string, mixed>>}|null Null when the feed is not available
     */
    public function news(string $feedId = ''): ?array
    {
        $url = self::DEFAULT_FEED;
        if ($feedId !== '' && Configure::read('globals.feed.' . $feedId) !== null) {
            $url = (string)Configure::read('globals.feed.' . $feedId)[0];
        }
        try {
            $document = (new RemoteXml())->fetch($url, '5min');
        } catch (\RuntimeException) {
            return null;
        }
        $channel = $document['rss']['channel'] ?? null;
        if (!$channel) {
            return null;
        }
        $items = $channel['item'] ?? [];
        if ($items && !array_is_list($items)) {
            $items = [$items];
        }

        return [$channel, $items];
    }

    /**
     * Atom development feed: [feed info, entries].
     *
     * @param string $feedId Key in globals.developmentfeed
     * @return array{0: array<string, mixed>, 1: array<int, array<string, mixed>>}|null Null when not configured or not available
     */
    public function development(string $feedId = ''): ?array
    {
        $details = $feedId === '' ? null : Configure::read('globals.developmentfeed.' . $feedId);
        if ($details === null) {
            return null;
        }
        try {
            $document = (new RemoteXml())->fetch((string)$details[0], '5min');
        } catch (\RuntimeException) {
            return null;
        }
        $feed = $document['feed'] ?? null;
        if (!$feed) {
            return null;
        }
        $entries = $feed['entry'] ?? [];
        if ($entries && !array_is_list($entries)) {
            $entries = [$entries];
        }

        return [$feed, $entries];
    }
}
