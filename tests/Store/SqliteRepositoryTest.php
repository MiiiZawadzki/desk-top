<?php

declare(strict_types=1);

namespace Tests\Store;

use App\Domain\Instance;
use App\Domain\Layout;
use App\Domain\User;
use App\Domain\WidgetConfig;
use App\Store\Db\Connection;
use App\Store\SqliteRepository;
use App\Store\SqliteUserRepository;
use PHPUnit\Framework\TestCase;
use Tests\Support\InMemoryDatabase;

final class SqliteRepositoryTest extends TestCase
{
    private Connection $db;

    protected function setUp(): void
    {
        $this->db = InMemoryDatabase::migrated();
    }

    /** A repository scoped to a freshly-created user. */
    private function make(string $email = 'owner@example.com'): SqliteRepository
    {
        return new SqliteRepository($this->db, $this->createUser($email));
    }

    private function createUser(string $email): int
    {
        $user = (new SqliteUserRepository($this->db))->add(new User(null, $email, 'hash'));
        return (int)$user->id;
    }

    private static function instance(string $type = 'clock', string $title = 'Widget'): Instance
    {
        return new Instance(
            id: null,
            type: $type,
            title: $title,
            enabled: true,
            layout: Layout::clamped(1, 1, 3, 2),
            config: WidgetConfig::fromArray(['tz' => 'UTC']),
        );
    }

    public function test_new_repository_has_empty_board(): void
    {
        self::assertSame([], $this->make()->all());
    }

    public function test_add_assigns_id_and_persists_fields(): void
    {
        $repo = $this->make();
        $saved = $repo->add(self::instance(title: 'My Clock'));

        self::assertNotNull($saved->id);
        $found = $repo->find($saved->id);
        self::assertSame('My Clock', $found?->title);
        self::assertSame('clock', $found?->type);
        self::assertTrue($found?->enabled);
        self::assertSame(['tz' => 'UTC'], $found?->config->toArray());
    }

    public function test_add_uses_the_first_free_place(): void
    {
        $repo = $this->make();
        $first = $repo->add(self::instance());
        self::assertEquals(new Layout(1, 1, 3, 2), $first->layout);
        self::assertEquals(new Layout(4, 1, 3, 2), $repo->add(self::instance())->layout);

        // A full-width widget in row 1 leaves no space before row 3.
        $repo->saveLayout([$first->id => new Layout(1, 1, 12, 2)]);
        $repo->saveLayout([$repo->all()[1]->id => new Layout(1, 3, 4, 2)]);
        self::assertEquals(new Layout(5, 3, 3, 2), $repo->add(self::instance())->layout);
    }

    public function test_add_does_not_squeeze_into_a_gap_that_is_too_small(): void
    {
        $repo = $this->make();
        $ids = [$repo->add(self::instance())->id, $repo->add(self::instance())->id];
        $repo->saveLayout([$ids[0] => new Layout(1, 1, 5, 2), $ids[1] => new Layout(8, 1, 5, 4)]);

        self::assertEquals(new Layout(1, 3, 3, 2), $repo->add(self::instance())->layout);
    }

    public function test_update_persists_title_enabled_and_config(): void
    {
        $repo = $this->make();
        $saved = $repo->add(self::instance(title: 'Before'));

        $returned = $repo->update(
            $saved->withTitle('After')
                  ->withEnabled(false)
                  ->withConfig(WidgetConfig::fromArray(['tz' => 'CET']))
        );

        // update() returns the freshly-saved row.
        self::assertSame('After', $returned?->title);
        self::assertFalse($returned?->enabled);

        $found = $repo->find($saved->id);
        self::assertSame('After', $found?->title);
        self::assertFalse($found?->enabled);
        self::assertSame(['tz' => 'CET'], $found?->config->toArray());
    }

    public function test_update_of_missing_instance_returns_null(): void
    {
        $repo = $this->make();
        $ghost = new Instance(
            id: '9999',
            type: 'clock',
            title: 'Ghost',
            enabled: true,
            layout: Layout::clamped(1, 1, 3, 2),
            config: WidgetConfig::fromArray([]),
        );

        self::assertNull($repo->update($ghost));
    }

    public function test_save_layout_persists_grid_placement(): void
    {
        $repo = $this->make();
        $saved = $repo->add(self::instance());

        $repo->saveLayout([$saved->id => new Layout(2, 5, 4, 3)]);

        $found = $repo->find($saved->id);
        self::assertSame(2, $found?->layout->x);
        self::assertSame(5, $found?->layout->y);
        self::assertSame(4, $found?->layout->w);
        self::assertSame(3, $found?->layout->h);
    }

    public function test_delete_removes_and_reports_success(): void
    {
        $repo = $this->make();
        $saved = $repo->add(self::instance());

        self::assertTrue($repo->delete($saved->id));
        self::assertNull($repo->find($saved->id));
    }

    public function test_delete_missing_returns_false(): void
    {
        self::assertFalse($this->make()->delete('9999'));
    }

    public function test_find_missing_returns_null(): void
    {
        self::assertNull($this->make()->find('9999'));
    }

    public function test_all_returns_instances_ordered_by_id(): void
    {
        $repo = $this->make();
        $repo->add(self::instance(title: 'A'));
        $repo->add(self::instance(title: 'B'));

        $titles = array_map(static fn (Instance $i) => $i->title, $repo->all());
        self::assertSame(['A', 'B'], $titles);
    }

    public function test_instances_are_isolated_between_users(): void
    {
        $alice = new SqliteRepository($this->db, $this->createUser('alice@example.com'));
        $bob   = new SqliteRepository($this->db, $this->createUser('bob@example.com'));

        $aliceWidget = $alice->add(self::instance(title: 'Alice board'));
        $bob->add(self::instance(title: 'Bob board'));

        // Each user sees only their own board.
        self::assertSame(['Alice board'], array_map(static fn (Instance $i) => $i->title, $alice->all()));
        self::assertSame(['Bob board'], array_map(static fn (Instance $i) => $i->title, $bob->all()));

        // Bob cannot read, update, delete, or relayout Alice's widget by id.
        self::assertNull($bob->find($aliceWidget->id));
        self::assertNull($bob->update($aliceWidget->withTitle('Hacked')));
        self::assertFalse($bob->delete($aliceWidget->id));
        $bob->saveLayout([$aliceWidget->id => new Layout(9, 9, 1, 1)]);

        // Alice's widget is untouched and still hers.
        $reloaded = $alice->find($aliceWidget->id);
        self::assertSame('Alice board', $reloaded?->title);
        self::assertSame(1, $reloaded?->layout->x);
    }
}
