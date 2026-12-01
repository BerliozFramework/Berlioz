<?php
/*
 * This file is part of Berlioz framework.
 *
 * @license   https://opensource.org/licenses/MIT MIT License
 * @copyright 2026 Ronan GIRON
 * @author    Ronan GIRON <https://github.com/ElGigi>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code, to the root.
 */

declare(strict_types=1);

namespace Berlioz\Form\Tests;

use Berlioz\Form\Collection;
use Berlioz\Form\Exception\FormException;
use Berlioz\Form\Tests\Fake\FakeForm;
use Berlioz\Form\Type\Text;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use stdClass;

class CollectionTest extends TestCase
{
    public function testPrototypeClassName(): void
    {
        $collection = new Collection(['prototype' => Text::class]);
        $prototype = $collection->getPrototype();

        $this->assertInstanceOf(Text::class, $prototype);
        $this->assertSame($collection, $prototype->getParent());
        $this->assertInstanceOf(Text::class, $collection[0]);
        $this->assertNotSame($prototype, $collection[0]);
        $this->assertSame($collection, $collection[0]->getParent());
    }

    public function testPrototypeInstance(): void
    {
        $prototype = new Text();
        $collection = new Collection(['prototype' => $prototype]);

        $this->assertSame($prototype, $collection->getPrototype());
        $this->assertSame($collection, $prototype->getParent());
    }

    public static function provideInvalidPrototypeOptions(): iterable
    {
        yield 'missing' => [[], FormException::class];
        yield 'null' => [['prototype' => null], FormException::class];
        yield 'unknown class' => [['prototype' => 'UnknownPrototype'], FormException::class];
        yield 'unrelated class' => [['prototype' => stdClass::class], FormException::class];
        yield 'unrelated object' => [['prototype' => new stdClass()], FormException::class];
        yield 'integer' => [['prototype' => 42], FormException::class];
    }

    #[DataProvider('provideInvalidPrototypeOptions')]
    public function testInvalidPrototypeOptions(array $options, string $exception): void
    {
        $this->expectException($exception);

        new Collection($options);
    }

    public function testSetValueWithMaxElements(): void
    {
        $collection = new Collection(
            [
                'name' => 'collection',
                'min_elements' => 0,
                'max_elements' => 1,
                'prototype' => new Text(),
            ]
        );

        $collection->setValue(
            [
                0 => 'foo',
                1 => 'bar',
            ]
        );

        $this->assertCount(1, $collection);
        $this->assertSame([0 => 'foo'], $collection->getValue());
    }

    public function testSubmitValueWithMaxElements(): void
    {
        $form = new FakeForm('foo');
        $form->add(
            'collection',
            Collection::class,
            [
                'min_elements' => 0,
                'max_elements' => 1,
                'prototype' => new Text(),
            ]
        );

        $form->setSubmitted(true);
        $form->submitValue(
            [
                'collection' => [
                    0 => 'foo',
                    1 => 'bar',
                ],
            ]
        );

        $this->assertCount(1, $form['collection']);
        $this->assertSame([0 => 'foo'], $form['collection']->getValue());
    }
}
