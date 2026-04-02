<?php

declare(strict_types=1);

namespace VenueFlow\Tests\Unit\Admin;

use PHPUnit\Framework\TestCase;
use Brain\Monkey;
use Brain\Monkey\Actions;
use Mockery;
use VenueFlow\Core\Admin\ResourceEditPage;
use VenueFlow\Core\Database\ResourceRepositoryInterface;

final class ResourceEditPageTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Monkey\setUp();
    }

    protected function tearDown(): void
    {
        Mockery::close();
        Monkey\tearDown();
        parent::tearDown();
    }

    public function test_register_hooks_into_admin_menu(): void
    {
        $repo = $this->createMock(ResourceRepositoryInterface::class);
        $page = new ResourceEditPage($repo);
        Actions\expectAdded('admin_menu')->once();
        $page->register();

        $this->addToAssertionCount(1);
    }
}
