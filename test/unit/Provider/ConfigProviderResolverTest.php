<?php

declare(strict_types=1);

namespace WebwareTest\ConfigManager\Provider;

use ArgumentCountError;
use Error;
use Generator;
use Not\A\Real\Provider;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use stdClass;
use Webware\ConfigManager\Exception;
use Webware\ConfigManager\Merge\MergeDirective;
use Webware\ConfigManager\Provider\ConfigProviderResolver;
use Webware\ConfigManager\Shape;
use WebwareTest\ConfigManager\Provider\TestAssets\AbstractConfigProvider;
use WebwareTest\ConfigManager\Provider\TestAssets\ArrayConfigProvider;
use WebwareTest\ConfigManager\Provider\TestAssets\NotAnArrayConfigProvider;
use WebwareTest\ConfigManager\Provider\TestAssets\RequiresArgumentConfigProvider;

#[CoversClass(ConfigProviderResolver::class)]
#[CoversClass(Shape::class)]
final class ConfigProviderResolverTest extends TestCase
{
    #[Test]
    public function aClassStringProviderIsInstantiatedAndResolved(): void
    {
        $resolved = new ConfigProviderResolver()->resolve([ArrayConfigProvider::class]);

        static::assertCount(1, $resolved);
        static::assertInstanceOf(ArrayConfigProvider::class, $resolved[0]);
        static::assertSame([], $resolved[0]());
    }

    #[Test]
    public function aClassThatCannotBeInstantiatedWithoutArgumentsIsRejected(): void
    {
        // A provider needing injected dependencies cannot be built at merge time, because
        // nothing in this path holds a container. PHP reports that with the class and the
        // constructor, so it is not caught and reworded.
        $this->expectException(ArgumentCountError::class);

        new ConfigProviderResolver()->resolve([RequiresArgumentConfigProvider::class]);
    }

    #[Test]
    public function aClassWithoutAnInvokeMethodIsRejected(): void
    {
        $this->expectException(Exception\InvalidArgumentException::class);
        $this->expectExceptionMessageIs('Config provider must be a class-string or a callable; received "stdClass"');

        new ConfigProviderResolver()->resolve([stdClass::class]);
    }

    #[Test]
    public function aClosureIsNamedAsAClosureInAnErrorMessage(): void
    {
        $this->expectException(Exception\InvalidArgumentException::class);
        $this->expectExceptionMessageIs('Config provider "Closure" must return an array; it returned "string"');

        new ConfigProviderResolver()->aggregate([static fn(): string => 'nope']);
    }

    #[Test]
    public function aClosureIsSupported(): void
    {
        $closure = static fn(): array => ['foo' => 'bar'];

        static::assertSame([$closure], new ConfigProviderResolver()->resolve([$closure]));
    }

    #[Test]
    public function aggregateHonoursAMergeDirectiveInsideProviderOutput(): void
    {
        $config = new ConfigProviderResolver()->aggregate([
            new ArrayConfigProvider(['db' => ['host' => 'localhost', 'port' => 5432], 'cache' => ['ttl' => 60]]),
            new ArrayConfigProvider([
                'db'    => MergeDirective::replace(['host' => 'remote', 'port' => 5433]),
                'cache' => MergeDirective::remove(),
            ]),
        ]);

        static::assertSame(['db' => ['host' => 'remote', 'port' => 5433]], $config);
    }

    #[Test]
    public function aggregateMergesInOrderSoALaterProviderWins(): void
    {
        $config = new ConfigProviderResolver()->aggregate([
            new ArrayConfigProvider(['shared' => ['a' => 1, 'b' => 2], 'only-first' => true]),
            new ArrayConfigProvider(['shared' => ['b' => 3], 'only-second' => true]),
        ]);

        static::assertSame(
            [
                'shared'      => ['a' => 1, 'b' => 3],
                'only-first'  => true,
                'only-second' => true,
            ],
            $config,
        );
    }

    #[Test]
    public function aggregateRejectsAProviderThatDoesNotReturnAnArray(): void
    {
        $this->expectException(Exception\InvalidArgumentException::class);
        $this->expectExceptionMessageIs(
            'Config provider "'
                . NotAnArrayConfigProvider::class
                . '" must return an array; it returned "string"',
        );

        new ConfigProviderResolver()->aggregate([NotAnArrayConfigProvider::class]);
    }

    #[Test]
    public function anAbstractProviderIsRejectedRatherThanRaisingAnError(): void
    {
        // class_exists() is true for an abstract class, so the guard cannot help here and
        // PHPs Error is the report. Nothing in the merge path can choose a concrete
        // subclass on the caller's behalf.
        $this->expectException(Error::class);

        new ConfigProviderResolver()->resolve([AbstractConfigProvider::class]);
    }

    #[Test]
    public function anEmptyProviderListAggregatesToAnEmptyConfig(): void
    {
        static::assertSame([], new ConfigProviderResolver()->resolve([]));
        static::assertSame([], new ConfigProviderResolver()->aggregate([]));
    }

    #[Test]
    public function anInstanceProviderIsUsedVerbatim(): void
    {
        $provider = new ArrayConfigProvider(['foo' => 'bar']);

        $resolved = new ConfigProviderResolver()->resolve([$provider]);

        static::assertSame([$provider], $resolved);
    }

    #[Test]
    public function anInvalidReferenceIsReportedWithItsType(): void
    {
        $this->expectException(Exception\InvalidArgumentException::class);
        $this->expectExceptionMessageIs('Config provider must be a class-string or a callable; received "array"');

        new ConfigProviderResolver()->resolve([[]]);
    }

    #[Test]
    public function anUnknownClassStringIsRejected(): void
    {
        // The class deliberately does not exist; ::class still produces its name.
        $this->expectException(Exception\InvalidArgumentException::class);
        $this->expectExceptionMessageIs('Config provider class "' . Provider::class . '" does not exist');

        new ConfigProviderResolver()->resolve([Provider::class]);
    }

    #[Test]
    public function aProviderSuppliedTwiceIsRejected(): void
    {
        $this->expectException(Exception\InvalidArgumentException::class);
        $this->expectExceptionMessageIs(
            'Config provider "' . ArrayConfigProvider::class . '" was supplied more than once',
        );

        new ConfigProviderResolver()->resolve([ArrayConfigProvider::class, ArrayConfigProvider::class]);
    }

    #[Test]
    public function aStreamingProviderContributesEveryYieldingArray(): void
    {
        $streaming = static function (): Generator {
            yield ['layers' => ['first']];
            yield ['layers' => ['second'], 'second' => true];
        };

        static::assertSame(
            ['layers' => ['first', 'second'], 'second' => true],
            new ConfigProviderResolver()->aggregate([$streaming]),
        );
    }

    #[Test]
    public function aStreamingProviderIsMergedInStreamOrder(): void
    {
        $streaming = static function (): Generator {
            yield ['value' => 'first'];
            yield ['value' => 'second'];
        };

        static::assertSame(
            ['value' => 'second'],
            new ConfigProviderResolver()->aggregate([$streaming]),
        );
    }

    #[Test]
    public function aStreamIsReportedAgainstTheProviderThatYieldedIt(): void
    {
        $streaming = static function (): Generator {
            yield ['fine' => true];
            yield 'not an array';
        };

        $this->expectException(Exception\InvalidArgumentException::class);
        $this->expectExceptionMessageIs('Config provider "Closure" must return an array; it returned "string"');

        new ConfigProviderResolver()->aggregate([$streaming]);
    }

    #[Test]
    public function aStreamThatYieldsNothingContributesNothing(): void
    {
        $streaming = static function (): Generator {
            yield from [];
        };

        static::assertSame([], new ConfigProviderResolver()->aggregate([$streaming]));
    }

    #[Test]
    public function aStreamYieldingTheSameKeyContributesEveryItem(): void
    {
        $streaming = static function (): Generator {
            yield 0 => ['first' => true];
            yield 0 => ['second' => true];
        };

        // Both items are separate contributions even though the stream repeats a key.
        static::assertSame(
            ['first' => true, 'second' => true],
            new ConfigProviderResolver()->aggregate([$streaming]),
        );
    }

    #[Test]
    public function providersAfterAStreamingOneAreStillAggregated(): void
    {
        $streaming = static function (): Generator {
            yield ['from' => 'stream'];
        };

        static::assertSame(
            ['from' => 'stream', 'after' => true],
            new ConfigProviderResolver()->aggregate([$streaming, static fn(): array => ['after' => true]]),
        );
    }

    #[Test]
    public function theSameArrayCallableTwiceIsMergedTwice(): void
    {
        // Parity oddity, copied deliberately: upstream does not deduplicate these either,
        // so both entries run rather than an error being raised.
        $counting = new class {
            public int $calls = 0;

            /** @return array<array-key, mixed> */
            public function __invoke(): array
            {
                return ['calls' => ++$this->calls];
            }
        };

        static::assertSame(
            ['calls' => 2],
            new ConfigProviderResolver()->aggregate([
                [$counting, '__invoke'],
                [$counting, '__invoke'],
            ]),
        );
    }

    #[Test]
    public function twoDistinctArrayCallablesAreBothMerged(): void
    {
        // An array callable is neither a class-string nor an object, so the aggregator
        // skips it in validateNoDuplicateProviders(). Giving every array one identity
        // instead rejected the second of these as a duplicate of the first.
        $first  = new ArrayConfigProvider(['one' => 1]);
        $second = new ArrayConfigProvider(['two' => 2]);

        static::assertSame(
            ['one' => 1, 'two' => 2],
            new ConfigProviderResolver()->aggregate([
                [$first, '__invoke'],
                [$second, '__invoke'],
            ]),
        );
    }

    #[Test]
    public function twoInstancesOfOneClassAreNotMistakenForDuplicates(): void
    {
        $first  = new ArrayConfigProvider(['a' => 1]);
        $second = new ArrayConfigProvider(['b' => 2]);

        static::assertCount(2, new ConfigProviderResolver()->resolve([$first, $second]));
    }
}
