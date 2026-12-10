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

use Flarum\Testing\integration\RetrievesAuthorizedUsers;
use Flarum\Testing\integration\TestCase;
use Flarum\User\User;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;

#[RunTestsInSeparateProcesses]
class QuickFollowSettingTest extends TestCase
{
    use RetrievesAuthorizedUsers;

    public function setUp(): void
    {
        parent::setUp();

        $this->extension('ianm-follow-users');

        $this->prepareDatabase([
            User::class => [
                $this->normalUser(),
            ],
        ]);
    }

    private function forumAttributes(): array
    {
        $response = $this->send(
            $this->request('GET', '/api', ['authenticatedAs' => 2])
        );

        $this->assertEquals(200, $response->getStatusCode());

        return json_decode($response->getBody()->getContents(), true)['data']['attributes'];
    }

    #[Test]
    public function quick_follow_is_off_by_default(): void
    {
        $attributes = $this->forumAttributes();

        $this->assertArrayHasKey('ianm-follow-users.quick-follow', $attributes);
        $this->assertNull($attributes['ianm-follow-users.quick-follow']);
    }

    #[Test]
    #[DataProvider('validLevels')]
    public function quick_follow_level_is_serialized(string $level): void
    {
        $this->setting('ianm-follow-users.quick-follow', $level);

        $this->assertSame($level, $this->forumAttributes()['ianm-follow-users.quick-follow']);
    }

    public static function validLevels(): array
    {
        return [
            'follow discussions' => ['follow'],
            'follow all'         => ['lurk'],
        ];
    }

    #[Test]
    #[DataProvider('invalidLevels')]
    public function invalid_quick_follow_level_is_treated_as_off(string $level): void
    {
        $this->setting('ianm-follow-users.quick-follow', $level);

        $this->assertNull($this->forumAttributes()['ianm-follow-users.quick-follow']);
    }

    public static function invalidLevels(): array
    {
        return [
            'empty'    => [''],
            'unfollow' => ['unfollow'],
            'unknown'  => ['everything'],
        ];
    }
}
