<?php

declare(strict_types=1);

namespace Tests\Widgets;

use App\Domain\Instance;
use App\Domain\Layout;
use App\Domain\WidgetConfig;
use App\Exception\HttpError;
use App\Widget\WidgetContext;
use App\Widgets\TodoList\TodoList;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class TodoListTest extends TestCase
{
    private string $dataDir;

    protected function setUp(): void
    {
        $this->dataDir = sys_get_temp_dir() . '/todolist-test-' . bin2hex(random_bytes(6));
        mkdir($this->dataDir);
    }

    protected function tearDown(): void
    {
        array_map(unlink(...), glob($this->dataDir . '/*') ?: []);
        rmdir($this->dataDir);
    }

    private function call(string $method, string $action, array $body = []): array
    {
        $instance = new Instance(
            id: '1',
            type: 'todolist',
            title: 'To-do',
            enabled: true,
            layout: Layout::clamped(1, 1, 3, 2),
            config: WidgetConfig::fromArray([]),
        );

        return (new TodoList())->handleAction(
            new WidgetContext($method, $action, $instance, $body, [], $this->dataDir)
        );
    }

    /** @return array<string, array{string}> */
    public static function writeActions(): array
    {
        return [
            'add'    => ['add'],
            'toggle' => ['toggle'],
            'edit'   => ['edit'],
            'delete' => ['delete'],
            'clear'  => ['clear'],
        ];
    }

    #[DataProvider('writeActions')]
    public function test_get_cannot_change_tasks(string $action): void
    {
        $id = $this->call('POST', 'add', ['text' => 'Buy milk'])['items'][0]['id'];
        $before = $this->call('POST', 'toggle', ['id' => $id]);

        try {
            $this->call('GET', $action, ['id' => $id, 'text' => 'Changed']);
            self::fail('GET should be rejected');
        } catch (HttpError $e) {
            self::assertSame(405, $e->status());
        }

        self::assertSame($before, $this->call('GET', 'list'));
    }

    public function test_cleanup_removes_the_tasks(): void
    {
        $this->call('POST', 'add', ['text' => 'Buy milk']);

        (new TodoList())->cleanup('1', $this->dataDir);

        self::assertSame([], $this->call('GET', 'list')['items']);
    }

    public function test_post_can_change_tasks(): void
    {
        $id = $this->call('POST', 'add', ['text' => 'Buy milk'])['items'][0]['id'];
        self::assertSame('Buy bread', $this->call('POST', 'edit', ['id' => $id, 'text' => 'Buy bread'])['items'][0]['text']);
        self::assertTrue($this->call('POST', 'toggle', ['id' => $id])['items'][0]['done']);
        self::assertSame([], $this->call('POST', 'clear')['items']);

        $id = $this->call('POST', 'add', ['text' => 'Call home'])['items'][0]['id'];
        self::assertSame([], $this->call('POST', 'delete', ['id' => $id])['items']);
    }
}
