<?php

declare(strict_types=1);

namespace App\Widget;

/** For widgets that keep their own data outside the instance config. */
interface CleanupWidgetInterface extends WidgetInterface
{
    /** Called after an instance is removed; delete everything stored for it. */
    public function cleanup(string $instanceId, string $dataDir): void;
}
