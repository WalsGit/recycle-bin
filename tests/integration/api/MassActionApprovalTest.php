<?php

namespace Walsgit\RecycleBin\Tests\integration\api;

use Flarum\Approval\Event\PostWasApproved;
use Flarum\Extend;
use Flarum\Testing\integration\RetrievesAuthorizedUsers;
use Flarum\Testing\integration\TestCase;
use PHPUnit\Framework\Attributes\Test;
use Walsgit\RecycleBin\Tests\integration\BinFixtures;

/**
 * Flarum Approval approves a post from the `Post\Event\Saving` event: hiding a pending
 * post approves it silently, and restoring it announces the approval.
 */
class MassActionApprovalTest extends TestCase
{
    use RetrievesAuthorizedUsers;
    use BinFixtures;

    /** @var array<int> */
    public static array $approved = [];

    protected function setUp(): void
    {
        parent::setUp();

        self::$approved = [];

        $this->extension('flarum-flags', 'flarum-approval', 'walsgit-recycle-bin');

        $this->extend(
            (new Extend\Event())
                ->listen(PostWasApproved::class, function (PostWasApproved $event) {
                    self::$approved[] = $event->post->id;
                })
        );

        $this->prepareDatabase([
            'users' => [
                $this->normalUser(), // id 2
            ],
            'discussions' => [
                $this->discussionData(1, false, 2),
            ],
            'posts' => [
                // Hidden while pending: silently approved
                ['is_approved' => true, 'is_approved_silently' => true] + $this->postData(1, 1, true, 'comment', '<t>Silent</t>', 2),
                // Hidden and still pending
                ['is_approved' => false] + $this->postData(2, 1, true, 'comment', '<t>Pending</t>', 2),
            ],
        ]);
    }

    #[Test]
    public function restoring_pending_posts_announces_their_approval(): void
    {
        $response = $this->send(
            $this->request('POST', '/api/recycle-bin/mass-posts', [
                'authenticatedAs' => 1,
                'json' => ['action' => 'restore', 'ids' => [1, 2]],
            ])
        );

        $this->assertEquals(200, $response->getStatusCode(), (string) $response->getBody());
        $this->assertEqualsCanonicalizing([1, 2], self::$approved);

        foreach ($this->database()->table('posts')->whereIn('id', [1, 2])->get() as $post) {
            $this->assertNull($post->hidden_at);
            $this->assertEquals(1, $post->is_approved);
            $this->assertEquals(0, $post->is_approved_silently);
        }
    }
}
