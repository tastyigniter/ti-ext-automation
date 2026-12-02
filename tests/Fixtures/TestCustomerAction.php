<?php

declare(strict_types=1);

namespace Igniter\Automation\Tests\Fixtures;

use Override;

class TestCustomerAction extends TestAction
{
    #[Override]
    public function actionDetails(): array
    {
        return [
            'name' => 'Test customer action',
            'description' => 'Test customer action description',
        ];
    }

    #[Override]
    public function eventGroups(): array
    {
        return ['customer'];
    }
}
