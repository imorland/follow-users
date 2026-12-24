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
use Flarum\Queue\AbstractJob;
use Flarum\User\User;
use IanM\FollowUsers\Notifications\NewDiscussionBlueprint;

class SendNotificationWhenDiscussionIsStarted extends AbstractJob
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

        // Neither the followers loaded on the author nor the groups and permissions
        // loaded on each follower may reach the syncer: it queues both in full.
        $visibleTo = $author->followedBy()
            ->with('groups')
            ->get()
            // A post is only visible when its discussion is.
            ->filter(fn (User $user) => $firstPost->isVisibleTo($user))
            ->modelKeys();

        $notifications->sync(
            new NewDiscussionBlueprint($this->discussion, $firstPost),
            User::query()->findMany($visibleTo)->all()
        );
    }
}
