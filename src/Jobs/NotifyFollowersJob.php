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

use Flarum\Post\Post;
use Flarum\Queue\AbstractJob;
use Flarum\User\User;

abstract class NotifyFollowersJob extends AbstractJob
{
    /**
     * @return User[]
     */
    protected function recipients(User $author, Post $post, ?string $subscription = null): array
    {
        $followers = $author->followedBy();

        if ($subscription !== null) {
            $followers->wherePivot('subscription', $subscription);
        }

        // The syncer queues the author and the recipients in full, so everything loaded
        // to choose them stays on a copy of the author and on models fetched only for this.
        $followed = clone $author;

        $ids = $followers
            ->with('groups')
            ->get()
            // Following can be prevented after the fact, which leaves the follow in place.
            // A post is only visible when its discussion is.
            ->filter(fn (User $follower) => $follower->can('follow', $followed) && $post->isVisibleTo($follower))
            ->modelKeys();

        return User::query()->findMany($ids)->all();
    }
}
