<?php

/*
 * This file is part of ianm/follow-users
 *
 *  Copyright (c) Ian Morland.
 *
 * For the full copyright and license information, please view the LICENSE.md
 * file that was distributed with this source code.
 *
 */

namespace IanM\FollowUsers\Jobs;

use Flarum\Discussion\Discussion;
use Flarum\Notification\NotificationSyncer;
use IanM\FollowUsers\Notifications\NewDiscussionBlueprint;

class SendNotificationWhenDiscussionIsStarted extends NotifyFollowersJob
{
    public function __construct(protected Discussion $discussion)
    {
        parent::__construct();
    }

    public function handle(NotificationSyncer $notifications): void
    {
        $firstPost = $this->discussion->firstPost ?? $this->discussion->posts()->where('number', 1)->first();
        $author = $this->discussion->user;

        if (!$firstPost || !$author) {
            return;
        }

        $notifications->sync(
            new NewDiscussionBlueprint($this->discussion, $firstPost),
            $this->recipients($author, $firstPost)
        );
    }
}
