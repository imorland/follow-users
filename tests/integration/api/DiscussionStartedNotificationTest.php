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
use Flarum\Testing\integration\RetrievesAuthorizedUsers;
use Flarum\Testing\integration\TestCase;
use Flarum\User\User;
use IanM\FollowUsers\FollowState;
use IanM\FollowUsers\Jobs\SendNotificationWhenDiscussionIsStarted;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Mail\Events\MessageSending;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Mime\Email;

#[RunTestsInSeparateProcesses]
class DiscussionStartedNotificationTest extends TestCase
{
    use RetrievesAuthorizedUsers;

    /** @var Email[] */
    protected array $emails = [];

    public function setUp(): void
    {
        parent::setUp();

        $this->extension('ianm-follow-users');

        $this->prepareDatabase([
            User::class => [
                $this->normalUser(),
                ['id' => 3, 'username' => 'follower', 'email' => 'follower@machine.local', 'is_email_confirmed' => true],
                ['id' => 4, 'username' => 'lurker', 'email' => 'lurker@machine.local', 'is_email_confirmed' => true],
                ['id' => 5, 'username' => 'noemail', 'email' => 'noemail@machine.local', 'is_email_confirmed' => true, 'preferences' => json_encode(['notify_newDiscussionByUser_email' => false])],
                ['id' => 6, 'username' => 'stranger', 'email' => 'stranger@machine.local', 'is_email_confirmed' => true],
            ],
            'user_followers' => [
                ['id' => 1, 'user_id' => 3, 'followed_user_id' => 2, 'subscription' => 'follow', 'created_at' => '2024-01-01 00:00:00', 'updated_at' => '2024-01-01 00:00:00'],
                ['id' => 2, 'user_id' => 4, 'followed_user_id' => 2, 'subscription' => 'lurk', 'created_at' => '2024-01-01 00:00:00', 'updated_at' => '2024-01-01 00:00:00'],
                ['id' => 3, 'user_id' => 5, 'followed_user_id' => 2, 'subscription' => 'follow', 'created_at' => '2024-01-01 00:00:00', 'updated_at' => '2024-01-01 00:00:00'],
            ],
        ]);
    }

    protected function allowedRepeatedQueries(): array
    {
        $grammar = $this->database()->getQueryGrammar();

        return [
            // Core sends each recipient their own email job, which restores that recipient.
            'from '.$grammar->wrapTable('users').' where '.$grammar->wrap('users.id').' = ? limit ?',
        ];
    }

    protected function startDiscussion(): int
    {
        $this->app()->getContainer()->make(Dispatcher::class)->listen(
            MessageSending::class,
            function (MessageSending $event) {
                $this->emails[] = $event->message;

                // Cancels the send, so no mail leaves the test run.
                return false;
            }
        );

        $response = $this->send($this->request('POST', '/api/discussions', [
            'authenticatedAs' => 2,
            'json'            => [
                'data' => [
                    'type'       => 'discussions',
                    'attributes' => [
                        'title'   => 'A followed discussion',
                        'content' => 'The opening post',
                    ],
                ],
            ],
        ]));

        $this->assertEquals(201, $response->getStatusCode(), (string) $response->getBody());

        return (int) json_decode($response->getBody(), true)['data']['id'];
    }

    /** @return int[] */
    protected function alertedUserIds(): array
    {
        return Notification::query()->where('type', 'newDiscussionByUser')->orderBy('user_id')->pluck('user_id')->all();
    }

    /** @return string[] */
    protected function emailedAddresses(): array
    {
        $addresses = array_map(fn (Email $email) => $email->getTo()[0]->getAddress(), $this->emails);
        sort($addresses);

        return $addresses;
    }

    #[Test]
    public function followers_are_alerted_when_a_discussion_is_started()
    {
        $this->startDiscussion();

        $this->assertEquals([3, 4, 5], $this->alertedUserIds());
    }

    #[Test]
    public function followers_who_enabled_email_are_emailed_when_a_discussion_is_started()
    {
        $id = $this->startDiscussion();

        $this->assertEquals(['follower@machine.local', 'lurker@machine.local'], $this->emailedAddresses());

        $email = $this->emails[0];

        $this->assertStringContainsString('normal started a discussion', $email->getSubject());

        foreach ([$email->getHtmlBody(), $email->getTextBody()] as $body) {
            $this->assertStringContainsString('A followed discussion', $body);
            $this->assertStringContainsString('The opening post', $body);
            $this->assertStringContainsString("/d/$id", $body);
        }
    }

    #[Test]
    public function followers_are_only_notified_once_a_held_discussion_is_approved()
    {
        $this->extension('flarum-flags', 'flarum-approval');
        $this->app();
        Permission::query()->where('permission', 'discussion.startWithoutApproval')->delete();

        $id = $this->startDiscussion();

        $this->assertSame([], $this->alertedUserIds());
        $this->assertSame([], $this->emails);

        $response = $this->send($this->request('PATCH', '/api/posts/'.Discussion::findOrFail($id)->first_post_id, [
            'authenticatedAs' => 1,
            'json'            => ['data' => ['attributes' => ['isApproved' => true]]],
        ]));

        $this->assertEquals(200, $response->getStatusCode(), (string) $response->getBody());
        $this->assertEquals([3, 4, 5], $this->alertedUserIds());
        $this->assertEquals(['follower@machine.local', 'lurker@machine.local'], $this->emailedAddresses());
    }

    #[Test]
    public function the_job_leaves_nothing_it_looked_up_on_the_author()
    {
        $discussion = Discussion::findOrFail($this->startDiscussion());

        $this->runJob($discussion);

        $this->assertTrue($discussion->relationLoaded('user'));
        $this->assertFalse($discussion->user->relationLoaded('followedBy'));
        $this->assertFalse($discussion->user->relationLoaded('groups'));
    }

    #[Test]
    public function nobody_is_notified_when_the_author_was_deleted_before_the_job_ran()
    {
        $id = $this->startDiscussion();
        Notification::query()->delete();
        User::findOrFail(2)->delete();

        $this->runJob(Discussion::findOrFail($id));

        $this->assertSame([], $this->alertedUserIds());
    }

    #[Test]
    public function nobody_is_notified_when_only_a_reply_is_left_by_the_time_the_job_runs()
    {
        $discussion = Discussion::findOrFail($this->startDiscussion());
        Notification::query()->delete();
        $discussion->posts()->update(['number' => 2]);
        Discussion::query()->whereKey($discussion->id)->update(['first_post_id' => null]);

        $this->runJob($discussion->refresh());

        $this->assertSame([], $this->alertedUserIds());
    }

    #[Test]
    public function only_followers_who_may_still_follow_are_notified_once_the_author_prevents_following()
    {
        $this->app();
        User::findOrFail(2)->setPreference('blocksFollow', true)->save();
        // Admins may follow anyone.
        FollowState::create(['user_id' => 1, 'followed_user_id' => 2, 'subscription' => 'follow']);

        $this->startDiscussion();

        $this->assertEquals([1], $this->alertedUserIds());
        $this->assertCount(1, $this->emails);
    }

    protected function runJob(Discussion $discussion): void
    {
        $this->app()->getContainer()->call([new SendNotificationWhenDiscussionIsStarted($discussion), 'handle']);
    }
}
