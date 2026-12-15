<?php

namespace Castor\Tests;

use Castor\Attribute\AsTask;
use Castor\TaskFilter;
use PHPUnit\Framework\TestCase;

class TaskFilterTest extends TestCase
{
    public function testOnly(): void
    {
        $filter = TaskFilter::only('qa:*', 'build');

        $this->assertTrue($filter(new AsTask('lint', 'qa')));
        $this->assertTrue($filter(new AsTask('fix', 'qa:cs')));
        $this->assertTrue($filter(new AsTask('build', '')));
        $this->assertFalse($filter(new AsTask('build', 'docker')));
        $this->assertFalse($filter(new AsTask('qa', '')));
    }

    public function testExcept(): void
    {
        $filter = TaskFilter::except('qa:*');

        $this->assertFalse($filter(new AsTask('lint', 'qa')));
        $this->assertTrue($filter(new AsTask('build', 'docker')));
    }
}
