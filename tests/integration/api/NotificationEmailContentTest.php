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
use Flarum\Extend;
use Flarum\Http\RequestUtil;
use Flarum\Post\Post;
use Flarum\Testing\integration\RetrievesAuthorizedUsers;
use Flarum\Testing\integration\TestCase;
use Flarum\User\User;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Mail\Events\MessageSending;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Mime\Email;

#[RunTestsInSeparateProcesses]
class NotificationEmailContentTest extends TestCase
{
    use RetrievesAuthorizedUsers;

    /** @var array<string, Email> */
    protected array $emails = [];

    public function setUp(): void
    {
        parent::setUp();

        $this->extension('ianm-follow-users');

        // Stands in for any formatter whose output depends on who is reading.
        $this->extend(
            (new Extend\Formatter())
                ->render(fn ($renderer, $context, $xml, $request) => str_replace('READER', $request ? RequestUtil::getActor($request)->username : 'nobody', $xml))
                ->unparse(fn ($context, $xml, $viewer) => str_replace('READER', $viewer->username ?? 'nobody', $xml))
        );

        $this->prepareDatabase([
            User::class => [
                $this->normalUser(),
                ['id' => 3, 'username' => 'alice', 'email' => 'alice@machine.local', 'is_email_confirmed' => true],
                ['id' => 4, 'username' => 'bob', 'email' => 'bob@machine.local', 'is_email_confirmed' => true],
            ],
            Discussion::class => [
                ['id' => 1, 'title' => 'An existing discussion', 'user_id' => 1, 'first_post_id' => 1, 'comment_count' => 1, 'last_post_number' => 1, 'created_at' => '2024-01-01 00:00:00'],
            ],
            Post::class => [
                ['id' => 1, 'discussion_id' => 1, 'number' => 1, 'user_id' => 1, 'type' => 'comment', 'content' => '<t><p>First</p></t>', 'created_at' => '2024-01-01 00:00:00'],
            ],
            'user_followers' => [
                ['id' => 1, 'user_id' => 3, 'followed_user_id' => 2, 'subscription' => 'lurk', 'created_at' => '2024-01-01 00:00:00', 'updated_at' => '2024-01-01 00:00:00'],
                ['id' => 2, 'user_id' => 4, 'followed_user_id' => 2, 'subscription' => 'lurk', 'created_at' => '2024-01-01 00:00:00', 'updated_at' => '2024-01-01 00:00:00'],
            ],
        ]);
    }

    protected function create(string $type, array $data): void
    {
        $this->app()->getContainer()->make(Dispatcher::class)->listen(
            MessageSending::class,
            function (MessageSending $event) {
                $this->emails[$event->message->getTo()[0]->getAddress()] = $event->message;

                // Cancels the send, so no mail leaves the test run.
                return false;
            }
        );

        $response = $this->send($this->request('POST', '/api/'.$type, [
            'authenticatedAs' => 2,
            'json'            => ['data' => ['type' => $type] + $data],
        ]));

        $this->assertEquals(201, $response->getStatusCode(), (string) $response->getBody());
    }

    protected function assertEachRecipientReadsTheirOwnVersion(): void
    {
        foreach (['alice', 'bob'] as $username) {
            $this->assertArrayHasKey("$username@machine.local", $this->emails);

            $email = $this->emails["$username@machine.local"];

            $this->assertStringContainsString("Written for $username.", $email->getHtmlBody());
            $this->assertStringContainsString("Written for $username.", $email->getTextBody());
        }
    }

    #[Test]
    public function new_discussion_emails_show_the_post_as_the_recipient_sees_it()
    {
        $this->create('discussions', [
            'attributes' => ['title' => 'A new discussion', 'content' => 'Written for READER.'],
        ]);

        $this->assertEachRecipientReadsTheirOwnVersion();
    }

    #[Test]
    public function new_post_emails_show_the_post_as_the_recipient_sees_it()
    {
        $this->create('posts', [
            'attributes'    => ['content' => 'Written for READER.'],
            'relationships' => ['discussion' => ['data' => ['type' => 'discussions', 'id' => '1']]],
        ]);

        $this->assertEachRecipientReadsTheirOwnVersion();
    }
}
