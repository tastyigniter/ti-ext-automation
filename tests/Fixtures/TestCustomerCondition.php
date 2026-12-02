<?php

declare(strict_types=1);

namespace Igniter\Automation\Tests\Fixtures;

use Override;

class TestCustomerCondition extends TestAttributeCondition
{
    #[Override]
    public function conditionDetails(): array
    {
        return [
            'name' => 'Test customer attribute',
            'description' => 'Test customer attribute description',
        ];
    }

    #[Override]
    public function eventGroups(): array
    {
        return ['customer'];
    }
}
