<?php

declare(strict_types=1);

namespace App\Widget;

interface ActionWidgetInterface extends WidgetInterface
{
    /**
     * Runs one widget action. GET requests skip the CSRF check, so an action that
     * changes data must reject them (see $ctx->method).
     */
    public function handleAction(WidgetContext $ctx): array;
}
