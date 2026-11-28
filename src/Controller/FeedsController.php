<?php
declare(strict_types=1);

namespace App\Controller;

use App\Service\FeedService;

/**
 * News (RSS) and development (Atom) feeds.
 */
class FeedsController extends AppController
{
    /**
     * @return \Cake\Http\Response|null
     */
    public function index()
    {
        return $this->redirectHome(__('That was not a valid request...'));
    }

    /**
     * News feed.
     *
     * @param string $feedId Key in globals.feed
     * @return void
     */
    public function view(string $feedId = ''): void
    {
        $feed = (new FeedService())->news($feedId);
        [$feedInfo, $data] = $feed ?? [[], []];
        $this->set(compact('feedInfo', 'data'));
    }
}
