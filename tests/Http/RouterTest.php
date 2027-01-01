<?php

declare(strict_types=1);

namespace Tests\Http;

use App\Auth\AuthService;
use App\Http\Controller\AuthController;
use App\Http\Controller\DashboardController;
use App\Http\Controller\InstanceController;
use App\Http\Controller\LayoutController;
use App\Http\Controller\WidgetActionController;
use App\Http\Controller\WidgetController;
use App\Http\Request;
use App\Http\Response;
use App\Http\Router;
use App\InstanceService;
use App\Log\FileLogger;
use App\Renderer;
use App\Store\Db\Connection;
use App\Store\SqliteRepository;
use App\Store\SqliteUserRepository;
use App\UserService;
use App\Widget\WidgetRegistry;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use Tests\Support\InMemoryDatabase;

/** Sends requests through the real router, controllers and widgets. */
final class RouterTest extends TestCase
{
    private const string CSRF = 'test-token';
    private const string EMAIL = 'a@example.com';
    private const string PASSWORD = 'long-enough';

    private Connection $db;
    private Router $router;
    private int $userId;
    private string $dataDir;

    protected function setUp(): void
    {
        $this->dataDir = sys_get_temp_dir() . '/router-test-' . bin2hex(random_bytes(6));
        mkdir($this->dataDir);

        $this->db = InMemoryDatabase::migrated();
        $registry = new WidgetRegistry();
        $registry->discover(dirname(__DIR__, 2) . '/widgets');
        $users = new SqliteUserRepository($this->db);
        $auth = new AuthService($users);
        $user = (new UserService($this->db, $users, $auth, $registry))->create(self::EMAIL, self::PASSWORD);
        $this->userId = (int)$user->id;

        $repo = new SqliteRepository($this->db, $this->userId);
        $logger = new FileLogger($this->dataDir . '/app.log');
        $service = new InstanceService($repo, $registry, $logger, $this->dataDir);

        $this->router = new Router(
            new DashboardController($repo, self::CSRF),
            new WidgetController($repo, $registry, new Renderer($registry), $logger),
            new WidgetActionController($repo, $registry, $this->dataDir),
            new InstanceController($repo, $service),
            new LayoutController($service),
            new AuthController($auth, self::CSRF),
            self::CSRF,
        );

        $_SESSION = [];
    }

    protected function tearDown(): void
    {
        $_SESSION = [];
        array_map(unlink(...), glob($this->dataDir . '/*') ?: []);
        rmdir($this->dataDir);
    }

    private function signIn(): void
    {
        $_SESSION['user_id'] = (string)$this->userId;
    }

    /** @param  array<string, string>  $headers */
    private function send(
        string $method,
        string $path,
        array $body = [],
        array $query = [],
        array $headers = ['x-csrf-token' => self::CSRF],
    ): Response {
        return $this->router->dispatch(new Request($method, $path, $query, $headers, (string)json_encode($body)));
    }

    private function createWidget(string $type): string
    {
        $response = $this->send('POST', '/api/instances', ['type' => $type]);
        self::assertSame(201, $response->status);

        return json_decode($response->body, true)['instance']['id'];
    }

    public function test_unknown_path_and_wrong_method(): void
    {
        self::assertSame(404, $this->send('GET', '/nope')->status);
        self::assertSame(405, $this->send('POST', '/')->status);
    }

    public function test_guests_only_reach_the_login_page(): void
    {
        self::assertSame(200, $this->send('GET', '/login')->status);
        self::assertSame(302, $this->send('GET', '/')->status);
        self::assertSame(401, $this->send('GET', '/api/instances')->status);
        self::assertSame(401, $this->send('POST', '/api/instances', ['type' => 'clock'])->status);
    }

    /** @return array<string, array{array<string, string>}> */
    public static function badCsrf(): array
    {
        return [
            'no token'     => [[]],
            'wrong token'  => [['x-csrf-token' => 'wrong']],
            'other origin' => [['x-csrf-token' => self::CSRF, 'host' => 'app.test', 'origin' => 'https://evil.test']],
        ];
    }

    /** @param  array<string, string>  $headers */
    #[DataProvider('badCsrf')]
    public function test_writes_need_a_valid_csrf_token(array $headers): void
    {
        $this->signIn();

        self::assertSame(403, $this->send('POST', '/api/instances', ['type' => 'clock'], headers: $headers)->status);
    }

    #[RunInSeparateProcess]
    public function test_login_starts_a_new_session(): void
    {
        ini_set('session.use_cookies', '0');
        session_start();
        $_SESSION['csrf'] = self::CSRF;
        $before = session_id();

        $response = $this->send('POST', '/login', ['email' => self::EMAIL, 'password' => self::PASSWORD]);

        self::assertSame(200, $response->status);
        self::assertNotSame($before, session_id());
        self::assertNotSame(self::CSRF, $_SESSION['csrf']);
        self::assertSame(200, $this->send('GET', '/')->status);

        self::assertSame(200, $this->send('POST', '/logout')->status);
        self::assertSame(302, $this->send('GET', '/')->status);
    }

    public function test_wrong_password_is_rejected(): void
    {
        $wrong = ['email' => self::EMAIL, 'password' => 'wrong'];

        self::assertSame(401, $this->send('POST', '/login', $wrong)->status);
    }

    public function test_the_board_can_be_emptied(): void
    {
        $this->signIn();
        foreach (json_decode($this->send('GET', '/api/instances')->body, true)['instances'] as $instance) {
            self::assertSame(200, $this->send('DELETE', '/api/instances', query: ['id' => $instance['id']])->status);
        }

        self::assertSame(200, $this->send('GET', '/')->status);
        self::assertSame(['instances' => []], json_decode($this->send('GET', '/api/instances')->body, true));
    }

    public function test_removing_a_todo_widget_removes_its_tasks(): void
    {
        $this->signIn();
        $id = $this->createWidget('todolist');
        $add = ['instance' => $id, 'action' => 'add'];
        self::assertSame(200, $this->send('POST', '/api/widget/action', ['text' => 'Buy milk'], $add)->status);

        self::assertSame(200, $this->send('DELETE', '/api/instances', query: ['id' => $id])->status);

        $todos = new \PDO('sqlite:' . $this->dataDir . '/todolist.sqlite');
        self::assertSame(0, (int)$todos->query('SELECT COUNT(*) FROM todo_items')->fetchColumn());
    }

    public function test_widget_settings_are_saved_and_checked(): void
    {
        $this->signIn();
        $query = ['id' => $this->createWidget('clock')];
        $config = ['title' => 'Home', 'face' => 'Not a face', 'unknown' => 'x'];

        $response = $this->send('PATCH', '/api/instances', ['config' => $config], $query);

        self::assertSame(200, $response->status);
        self::assertEquals(
            ['title' => 'Home', 'face' => 'Digital'],
            json_decode($response->body, true)['instance']['config'],
        );
    }

    public function test_bad_input_gets_a_clean_error(): void
    {
        self::assertSame(422, $this->send('POST', '/login', ['email' => ['x'], 'password' => 'y'])->status);

        $this->signIn();
        $todo = $this->createWidget('todolist');
        $id = ['id' => $todo];

        self::assertSame(404, $this->send('GET', '/api/widget', query: ['instance' => ['1']])->status);
        self::assertSame(422, $this->send('POST', '/api/instances', ['type' => ['clock']])->status);
        self::assertSame(422, $this->send('PATCH', '/api/instances', ['title' => ['x']], $id)->status);
        self::assertSame(422, $this->send('PATCH', '/api/instances', ['config' => ['title' => ['x']]], $id)->status);
        self::assertSame(200, $this->send('POST', '/api/layout', [['id' => ['x']]])->status);

        $add = ['instance' => $todo, 'action' => 'add'];
        self::assertSame(422, $this->send('POST', '/api/widget/action', ['text' => ['x']], $add)->status);
    }
}
