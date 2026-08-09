<?php

declare(strict_types=1);

namespace App\Store;

use App\Domain\Instance;
use App\Domain\Layout;
use App\Domain\WidgetConfig;
use App\Store\Db\Connection;
use Throwable;

final class SqliteRepository implements InstanceRepository
{
    /**
     * Every query is scoped to this user, so users never see each other's boards
     */
    public function __construct(
        private readonly Connection $db,
        private readonly ?int $userId,
    ) {
    }

    /** @return Instance[] */
    public function all(): array
    {
        $stmt = $this->db->prepare('SELECT * FROM instances WHERE user_id = ? ORDER BY id');
        $stmt->execute([$this->userId]);
        return array_map([self::class, 'toInstance'], $stmt->fetchAll());
    }

    public function find(string $id): ?Instance
    {
        $stmt = $this->db->prepare('SELECT * FROM instances WHERE id = ? AND user_id = ?');
        $stmt->execute([(int)$id, $this->userId]);
        $row = $stmt->fetch();
        return $row ? self::toInstance($row) : null;
    }

    /**
     * @throws Throwable
     */
    public function add(Instance $instance): Instance
    {
        $id = $this->db->transaction(function (Connection $db) use ($instance): int {
            // Place the new widget in the first free grid row below everything else.
            $bottomStmt = $db->prepare('SELECT COALESCE(MAX(y + h), 0) FROM instances WHERE user_id = ?');
            $bottomStmt->execute([$this->userId]);
            $bottom = (int)$bottomStmt->fetchColumn();
            $y = $bottom > 0 ? $bottom : 1;

            $stmt = $db->prepare(
                'INSERT INTO instances (user_id, type, title, enabled, x, y, w, h, config)
                 VALUES (:user_id, :type, :title, :enabled, :x, :y, :w, :h, :config)'
            );
            $stmt->execute([
                ':user_id' => $this->userId,
                ':type' => $instance->type,
                ':title' => $instance->title,
                ':enabled' => $instance->enabled ? 1 : 0,
                ':x' => 1,
                ':y' => $y,
                ':w' => $instance->layout->w,
                ':h' => $instance->layout->h,
                ':config' => self::encodeConfig($instance->config),
            ]);

            return (int)$db->lastInsertId();
        });

        return $this->find((string)$id);
    }

    public function update(Instance $instance): ?Instance
    {
        $stmt = $this->db->prepare('UPDATE instances SET title = ?, enabled = ?, config = ? WHERE id = ? AND user_id = ?');
        $stmt->execute([
            $instance->title,
            $instance->enabled ? 1 : 0,
            self::encodeConfig($instance->config),
            (int)$instance->id,
            $this->userId,
        ]);
        return $this->find((string)$instance->id);
    }

    public function delete(string $id): bool
    {
        $stmt = $this->db->prepare('DELETE FROM instances WHERE id = ? AND user_id = ?');
        $stmt->execute([(int)$id, $this->userId]);
        return $stmt->rowCount() > 0;
    }

    /** @param  array<string,Layout>  $byId
     * @throws Throwable
     */
    public function saveLayout(array $byId): void
    {
        $this->db->transaction(function (Connection $db) use ($byId): void {
            $stmt = $db->prepare('UPDATE instances SET x = ?, y = ?, w = ?, h = ? WHERE id = ? AND user_id = ?');
            foreach ($byId as $id => $layout) {
                $stmt->execute([$layout->x, $layout->y, $layout->w, $layout->h, (int)$id, $this->userId]);
            }
        });
    }

    /** @param  array<string,mixed>  $r */
    private static function toInstance(array $r): Instance
    {
        $config = json_decode((string)($r['config'] ?? '{}'), true) ?: [];

        return new Instance(
            id: (string)$r['id'],
            type: (string)$r['type'],
            title: (string)$r['title'],
            enabled: (bool)$r['enabled'],
            layout: new Layout((int)$r['x'], (int)$r['y'], (int)$r['w'], (int)$r['h']),
            config: WidgetConfig::fromArray($config),
        );
    }

    private static function encodeConfig(WidgetConfig $config): string
    {
        $values = $config->toArray();
        return json_encode(
            $values === [] ? new \stdClass() : $values,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        );
    }
}
