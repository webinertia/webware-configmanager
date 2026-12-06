<?php

declare(strict_types=1);

namespace WebwareTest\ConfigManager\Processor;

use ArrayIterator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Webware\ConfigManager\Config;
use Webware\ConfigManager\Exception;
use Webware\ConfigManager\Processor\Token as TokenProcessor;
use WebwareTest\ConfigManager\DeprecatedAssertionTrait;

use function iterator_to_array;

/**
 * Majority of tests are in WebwareTest\ConfigManager\ProcessorTest; this class contains
 * tests covering new functionality and/or specific bugs.
 */
#[CoversClass(TokenProcessor::class)]
final class TokenTest extends TestCase
{
    use DeprecatedAssertionTrait;

    #[Test]
    public function aConfigTokenRegistryIsFlattenedToArrays()
    {
        $processor = new TokenProcessor(new Config(['nested' => ['inner' => 'value']]));

        // Iterating the Config as a plain Traversable would keep the nested Config object.
        static::assertSame(['nested' => ['inner' => 'value']], $processor->tokens);
    }

    #[Test]
    public function anEmptyTokenNameIsLeftOutOfTheReplacementMap()
    {
        $processor = new class() extends TokenProcessor {
            /** @return array<array-key, mixed> */
            public function map(): array
            {
                return $this->buildMap();
            }
        };
        $processor->setTokens(['PLACEHOLDER' => 'substituted', '' => 'blank']);

        static::assertSame(['PLACEHOLDER' => 'substituted'], $processor->map());
    }

    #[Test]
    public function aSubclassCanBuildTheReplacementMap()
    {
        $processor = new class() extends TokenProcessor {
            /** @return array<array-key, mixed> */
            public function map(): array
            {
                return $this->buildMap();
            }
        };
        $processor->setTokens(['PLACEHOLDER' => 'substituted']);

        static::assertSame(['PLACEHOLDER' => 'substituted'], $processor->map());
    }

    #[Test]
    public function aTraversableTokenRegistryIsConvertedToAnArray()
    {
        $processor = new TokenProcessor(new ArrayIterator(['PLACEHOLDER' => 'substituted']));

        static::assertSame(['PLACEHOLDER' => 'substituted'], $processor->tokens);
    }

    #[Test]
    public function canEnableKeyProcessingViaConstructorArgument()
    {
        $processor = new TokenProcessor([], '', '', true);
        static::assertAttributeSame(
            value   : true,
            property: 'processKeys',
            instance: $processor,
        );
    }

    #[Test]
    public function invalidTokenRegistryIsRejected()
    {
        $this->expectException(Exception\InvalidArgumentException::class);
        $this->expectExceptionMessageIs('Cannot use string as token registry.');

        new TokenProcessor()->setTokens('not a registry');
    }

    #[Test]
    public function keyProcessingDisabledByDefault()
    {
        $processor = new TokenProcessor();
        static::assertAttributeSame(
            value   : false,
            property: 'processKeys',
            instance: $processor,
        );
    }

    #[Test]
    public function prefixAndSuffixAreExposed()
    {
        $processor = new TokenProcessor([], '##', '%%');

        static::assertSame('##', $processor->prefix);
        static::assertSame('%%', $processor->suffix);
    }

    #[Test]
    public function replacementMapIsCachedBetweenRuns()
    {
        $processor = new TokenProcessor(['TOKEN' => 'one'], '(', ')');

        static::assertSame('one', $processor->processValue('(TOKEN)'));
        static::assertSame('one', $processor->processValue('(TOKEN)'));
    }

    #[Test]
    public function setTokenRegistersASingleToken()
    {
        $processor = new TokenProcessor();
        $processor->setToken(
            token: 'TOKEN',
            value: 'replacement',
        );

        static::assertSame(['TOKEN' => 'replacement'], $processor->tokens);
    }

    #[Test]
    public function traversableValuesAreProcessedRecursively()
    {
        // @mago-expect lint:no-literal-password
        $processor = new TokenProcessor(['TOKEN' => 'replacement']);

        $result = $processor->processValue(new ArrayIterator(['TOKEN']));

        static::assertSame(['replacement'], iterator_to_array($result));
    }
}
