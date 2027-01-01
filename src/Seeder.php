<?php

declare(strict_types=1);

namespace App;

use App\Domain\Instance;
use App\Domain\Layout;
use App\Domain\WidgetConfig;
use App\Store\InstanceRepository;
use App\Widget\WidgetRegistry;

final readonly class Seeder
{
    private const array TYPES = ['clock', 'todolist', 'weather'];

    public function __construct(
        private InstanceRepository $repo,
        private WidgetRegistry $registry,
    ) {
    }

    /** Adds the starter board. Call it once, when the user is created. */
    public function seed(): void
    {
        foreach (self::TYPES as $type) {
            if (!$this->registry->has($type)) {
                continue;
            }

            $size = $this->registry->meta($type)['size'] ?? ['w' => 3, 'h' => 2];
            $this->repo->add(new Instance(
                id: null,
                type: $type,
                title: $this->registry->create($type)::label(),
                enabled: true,
                layout: Layout::clamped(1, 1, (int)$size['w'], (int)$size['h']),
                config: WidgetConfig::fromArray([]),
            ));
        }
    }
}
