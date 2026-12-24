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

use Flarum\Notification\NotificationSyncer;
use Flarum\Post\Post;
use IanM\FollowUsers\Notifications\NewPostByUserBlueprint;

class SendNotificationWhenFollowerPosted extends NotifyFollowersJob
{
    public function __construct(protected Post $post)
    {
        parent::__construct();
    }

    public function handle(NotificationSyncer $notifications): void
    {
        $author = $this->post->user;

        if (!$this->post->exists || !$author) {
            return;
        }

        $notifications->sync(
            new NewPostByUserBlueprint($this->post),
            $this->recipients($author, $this->post, 'lurk')
        );
    }
}
