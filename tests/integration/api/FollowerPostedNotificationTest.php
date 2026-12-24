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

namespace IanM\FollowUsers\Tests\integration\api;

use Flarum\Discussion\Discussion;
use Flarum\Group\Permission;
use Flarum\Notification\Notification;
use Flarum\Post\Post;
use Flarum\Testing\integration\RetrievesAuthorizedUsers;
use Flarum\Testing\integration\TestCase;
use Flarum\User\User;
use IanM\FollowUsers\FollowState;
use IanM\FollowUsers\Jobs\SendNotificationWhenFollowerPosted;
use Illuminate\Queue\Jobs\SyncJob;
use Illuminate\Queue\SyncQueue;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;

#[RunTestsInSeparateProcesses]
class FollowerPostedNotificationTest extends TestCase
{
    use RetrievesAuthorizedUsers;

    public function setUp(): void
    {
        parent::setUp();

        $this->extension('ianm-follow-users');

        $noEmail = json_encode(['notify_newPostByUser_email' => false]);

        $this->prepareDatabase([
            User::class => [
                $this->normalUser(),
                ['id' => 3, 'username' => 'follower', 'email' => 'follower@machine.local', 'is_email_confirmed' => true, 'preferences' => $noEmail],
                ['id' => 4, 'username' => 'lurker', 'email' => 'lurker@machine.local', 'is_email_confirmed' => true, 'preferences' => $noEmail],
            ],
            Discussion::class => [
                ['id' => 1, 'title' => 'A discussion', 'user_id' => 1, 'first_post_id' => 1, 'comment_count' => 2, 'last_post_number' => 2, 'created_at' => '2024-01-01 00:00:00'],
            ],
            Post::class => [
                ['id' => 1, 'discussion_id' => 1, 'number' => 1, 'user_id' => 1, 'type' => 'comment', 'content' => '<t><p>First</p></t>', 'created_at' => '2024-01-01 00:00:00'],
                ['id' => 2, 'discussion_id' => 1, 'number' => 2, 'user_id' => 2, 'type' => 'comment', 'content' => '<t><p>A reply</p></t>', 'created_at' => '2024-01-01 00:00:00'],
            ],
            'user_followers' => [
                ['id' => 1, 'user_id' => 3, 'followed_user_id' => 2, 'subscription' => 'follow', 'created_at' => '2024-01-01 00:00:00', 'updated_at' => '2024-01-01 00:00:00'],
                ['id' => 2, 'user_id' => 4, 'followed_user_id' => 2, 'subscription' => 'lurk', 'created_at' => '2024-01-01 00:00:00', 'updated_at' => '2024-01-01 00:00:00'],
            ],
        ]);
    }

    protected function runJob(): Post
    {
        $container = $this->app()->getContainer();
        $post = Post::findOrFail(2);

        $container->call([new SendNotificationWhenFollowerPosted($post), 'handle']);

        return $post;
    }

    /** @return int[] */
    protected function alertedUserIds(): array
    {
        return Notification::query()->where('type', 'newPostByUser')->orderBy('user_id')->pluck('user_id')->all();
    }

    #[Test]
    public function only_followers_of_all_activity_are_alerted()
    {
        $this->runJob();

        $this->assertEquals([4], $this->alertedUserIds());
    }

    #[Test]
    public function a_changed_follow_level_applies_to_the_next_job_in_the_same_process()
    {
        $this->runJob();
        Notification::query()->delete();
        FollowState::query()->where('user_id', 3)->update(['subscription' => 'lurk']);
        FollowState::query()->where('user_id', 4)->update(['subscription' => 'follow']);

        $this->runJob();

        $this->assertEquals([3], $this->alertedUserIds());
    }

    #[Test]
    public function followers_are_not_alerted_once_the_author_prevents_following()
    {
        $this->app();
        User::findOrFail(2)->setPreference('blocksFollow', true)->save();

        $this->runJob();

        $this->assertSame([], $this->alertedUserIds());
    }

    #[Test]
    public function the_job_leaves_nothing_it_looked_up_on_the_author()
    {
        $post = $this->runJob();

        $this->assertTrue($post->relationLoaded('user'));
        $this->assertFalse($post->user->relationLoaded('followedBy'));
        $this->assertFalse($post->user->relationLoaded('groups'));
    }

    #[Test]
    public function followers_are_not_alerted_once_the_author_may_not_be_followed()
    {
        $this->app();
        Permission::query()->where('permission', 'user.beFollowed')->delete();

        $this->runJob();

        $this->assertSame([], $this->alertedUserIds());
    }

    #[Test]
    public function the_queue_drops_the_job_when_the_post_was_deleted()
    {
        $queue = new class() extends SyncQueue {
            public function payloadFor(object $job): string
            {
                return $this->createPayload($job, 'default');
            }
        };
        $queue->setContainer($this->app()->getContainer());

        $post = Post::findOrFail(2);
        $payload = $queue->payloadFor(new SendNotificationWhenFollowerPosted($post));
        $post->delete();

        $job = new SyncJob($this->app()->getContainer(), $payload, 'sync', 'default');
        $job->fire();

        $this->assertTrue($job->isDeleted());
        $this->assertFalse($job->hasFailed());
    }

    #[Test]
    public function nobody_is_alerted_when_the_author_was_deleted_before_the_job_ran()
    {
        $this->app();
        User::findOrFail(2)->delete();

        // An undefined property read on null only raises a warning.
        set_error_handler(fn (int $level, string $message) => throw new \ErrorException($message, 0, $level), E_WARNING);

        try {
            $this->runJob();
        } finally {
            restore_error_handler();
        }

        $this->assertSame([], $this->alertedUserIds());
    }
}
