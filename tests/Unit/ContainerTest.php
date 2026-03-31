<?php

declare(strict_types=1);

namespace VenueFlow\Tests\Unit;

use PHPUnit\Framework\TestCase;
use VenueFlow\Core\Container;

final class ContainerTest extends TestCase
{
    public function test_get_returns_instance_from_factory(): void
    {
        $container = new Container();
        $container->set('foo', fn () => new \stdClass());

        $result = $container->get('foo');

        $this->assertInstanceOf(\stdClass::class, $result);
    }

    public function test_get_returns_same_instance_on_second_call(): void
    {
        $container = new Container();
        $container->set('foo', fn () => new \stdClass());

        $first = $container->get('foo');
        $second = $container->get('foo');

        $this->assertSame($first, $second);
    }

    public function test_get_throws_for_unknown_id(): void
    {
        $container = new Container();

        $this->expectException(\RuntimeException::class);
        $container->get('nonexistent');
    }

    public function test_has_returns_true_for_registered(): void
    {
        $container = new Container();
        $container->set('foo', fn () => new \stdClass());

        $this->assertTrue($container->has('foo'));
        $this->assertFalse($container->has('bar'));
    }

    public function test_set_replaces_existing_factory(): void
    {
        $container = new Container();
        $container->set('foo', fn () => (object) ['v' => 1]);

        $first = $container->get('foo');
        $this->assertSame(1, $first->v);

        $container->set('foo', fn () => (object) ['v' => 2]);

        $replaced = $container->get('foo');
        $this->assertSame(2, $replaced->v);
    }
}
