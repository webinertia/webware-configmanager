<?php

declare(strict_types=1);

namespace WebwareTest\ConfigManager\Reader;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Webware\ConfigManager\Exception;
use Webware\ConfigManager\Reader\Ini;

use const INI_SCANNER_NORMAL;
use const INI_SCANNER_TYPED;

#[CoversClass(Ini::class)]
final class IniTest extends AbstractReaderTestCase
{
    /** @return array<string, array{string}> */
    public static function emptySegmentKeyProvider(): array
    {
        return [
            'leading separator'  => ['.foo = 1'],
            'trailing separator' => ['foo. = 1'],
        ];
    }

    #[DataProvider('emptySegmentKeyProvider')]
    #[Test]
    public function aKeyWithAnEmptySegmentIsRejected(string $ini)
    {
        $this->expectException(Exception\RuntimeException::class);
        $this->expectExceptionMessageIsOrContains('Invalid key');

        new Ini()->fromString($ini);
    }

    #[Test]
    public function anAlternateNestSeparatorChangesHowKeysAreSplit()
    {
        $reader = new Ini();

        static::assertSame($reader, $reader->setNestSeparator('_'));
        static::assertSame('_', $reader->nestSeparator);

        // The default separator is a dot, so the underscore form only nests once the
        // separator has been changed.
        static::assertSame(['a' => ['b' => ['c' => '1']]], $reader->fromString('a_b_c = 1'));
    }

    #[Test]
    public function aNestedKeyDoesNotWrapTheConfigBuiltSoFar()
    {
        // Only a leading '0' segment wraps; every other first segment nests in place.
        static::assertSame(
            ['z' => '2', 'y' => ['a' => '1']],
            new Ini()->fromString("z = 2\ny.a = 1"),
        );
    }

    #[Test]
    public function anIncludeInAStringConfigIsRejectedBecauseThereIsNoDirectoryToResolveIt()
    {
        $this->expectException(Exception\RuntimeException::class);
        $this->expectExceptionMessageIs('Cannot process @include statement for a string config');

        new Ini()->fromString('@include = other.ini');
    }

    #[Test]
    public function anIncludeIsMergedIntoTheKeysOfTheIncludingFile()
    {
        static::assertSame(
            ['local' => 'local-value', 'foo' => 'foo'],
            new Ini()->fromFile($this->getTestAssetPath('include-merge-base')),
        );
    }

    #[Test]
    public function aSubKeyCreatesItsMissingParentSegment()
    {
        // "a" does not exist yet, so the parent has to be created before the recursion
        // writes into it.
        static::assertSame(
            ['b' => '2', 'a' => ['b' => '3']],
            new Ini()->fromFile($this->getTestAssetPath('nested-missing-parent')),
        );
    }

    #[Test]
    public function aSubKeyIsBuiltWhenASiblingKeySharesTheSecondSegment()
    {
        // "b" exists as a scalar, so reading the wrong segment as the existing value
        // would reject the sub-key that legitimately nests under "a".
        static::assertSame(
            ['a' => ['x' => '1', 'b' => '3'], 'b' => '2'],
            new Ini()->fromFile($this->getTestAssetPath('nested-sibling')),
        );
    }

    #[Test]
    public function aSubKeyOfAnExistingScalarIsRejected()
    {
        $this->expectException(Exception\RuntimeException::class);
        $this->expectExceptionMessageIs('Cannot create sub-key for "foo", as key already exists');

        new Ini()->fromString("foo = 1\nfoo.bar = 2");
    }

    #[Test]
    public function aZeroPrefixedKeyWrapsTheConfigBuiltSoFar()
    {
        // The '0' segment is wrapped rather than merged, which is the documented
        // behaviour for numeric root keys.
        static::assertSame(
            [0 => ['a' => '1', 'b' => '2']],
            new Ini()->fromString("a = 1\n0.b = 2"),
        );
    }

    #[Test]
    public function fromFileDontParseSections()
    {
        $reader = $this->reader;
        $reader->setProcessSections(false);

        $arrayIni = $reader->fromFile($this->getTestAssetPath('sections'));

        static::assertSame('staging', $arrayIni['env']);
        static::assertSame('foo', $arrayIni['production_key']);
        static::assertSame('bar', $arrayIni['staging_key']);
    }

    #[Test]
    public function fromFileIgnoresNestingInSectionNamesWhenSectionsNotProcessed()
    {
        $reader = $this->reader;
        $reader->setProcessSections(false);

        $arrayIni = $reader->fromFile($this->getTestAssetPath('nested-sections'));

        static::assertArrayNotHasKey('environments.production', $arrayIni);
        static::assertArrayNotHasKey('environments.staging', $arrayIni);
        static::assertArrayNotHasKey('environments', $arrayIni);
        static::assertArrayNotHasKey('production', $arrayIni);
        static::assertArrayNotHasKey('staging', $arrayIni);
        static::assertSame('staging', $arrayIni['env']);
        static::assertSame('foo', $arrayIni['production_key']);
        static::assertSame('bar', $arrayIni['staging_key']);
    }

    #[Test]
    public function fromFileParseSections()
    {
        $arrayIni = $this->reader->fromFile($this->getTestAssetPath('sections'));

        static::assertSame('production', $arrayIni['production']['env']);
        static::assertSame('foo', $arrayIni['production']['production_key']);
        static::assertSame('staging', $arrayIni['staging : production']['env']);
        static::assertSame('bar', $arrayIni['staging : production']['staging_key']);
    }

    #[Test]
    public function fromFileWithoutTypes()
    {
        $arrayIni = $this->reader->fromFile($this->getTestAssetPath('types'));

        static::assertSame('Bob Smith', $arrayIni['production']['name']);
        static::assertSame('55', $arrayIni['production']['age']);
        static::assertSame('55', $arrayIni['production']['age_str']);
        static::assertSame('1', $arrayIni['production']['is_married']);
        static::assertSame('', $arrayIni['production']['is_employed']);
        static::assertSame('', $arrayIni['production']['employer']);
    }

    #[Test]
    public function fromFileWithTypes()
    {
        $reader = $this->reader;
        $reader->setTypedMode(true);
        $arrayIni = $reader->fromFile($this->getTestAssetPath('types'));

        static::assertSame('Bob Smith', $arrayIni['production']['name']);
        static::assertSame(55, $arrayIni['production']['age']);
        static::assertSame('55', $arrayIni['production']['age_str']);
        static::assertTrue($arrayIni['production']['is_married']);
        static::assertFalse($arrayIni['production']['is_employed']);
        static::assertNull($arrayIni['production']['employer']);
    }

    #[Test]
    public function fromString()
    {
        $ini = <<<ECS
            test= "foo"
            bar[]= "baz"
            bar[]= "foo"

            ECS;

        $arrayIni = $this->reader->fromString($ini);
        static::assertSame('foo', $arrayIni['test']);
        static::assertSame('baz', $arrayIni['bar'][0]);
        static::assertSame('foo', $arrayIni['bar'][1]);
    }

    #[Test]
    public function fromStringDontParseSections()
    {
        $ini = <<<ECS
            [production]
            env='production'
            production_key='foo'

            [staging : production]
            env='staging'
            staging_key='bar'

            ECS;
        $reader = $this->reader;
        $reader->setProcessSections(false);

        $arrayIni = $reader->fromString($ini);

        static::assertSame('staging', $arrayIni['env']);
        static::assertSame('foo', $arrayIni['production_key']);
        static::assertSame('bar', $arrayIni['staging_key']);
    }

    #[Test]
    public function fromStringIgnoresNestingInSectionNamesWhenSectionsNotProcessed()
    {
        $ini = <<<ECS
            [environments.production]
            env='production'
            production_key='foo'

            [environments.staging]
            env='staging'
            staging_key='bar'
            ECS;
        $reader = $this->reader;
        $reader->setProcessSections(false);

        $arrayIni = $reader->fromString($ini);

        static::assertArrayNotHasKey('environments.production', $arrayIni);
        static::assertArrayNotHasKey('environments.staging', $arrayIni);
        static::assertArrayNotHasKey('environments', $arrayIni);
        static::assertArrayNotHasKey('production', $arrayIni);
        static::assertArrayNotHasKey('staging', $arrayIni);
        static::assertSame('staging', $arrayIni['env']);
        static::assertSame('foo', $arrayIni['production_key']);
        static::assertSame('bar', $arrayIni['staging_key']);
    }

    #[Test]
    public function fromStringNested()
    {
        $ini = <<<ECS
            bla.foo.bar = foobar
            bla.foobar[] = foobarArray
            bla.foo.baz[] = foobaz1
            bla.foo.baz[] = foobaz2

            ECS;

        $arrayIni = $this->reader->fromString($ini);
        static::assertSame('foobar', $arrayIni['bla']['foo']['bar']);
        static::assertSame('foobarArray', $arrayIni['bla']['foobar'][0]);
        static::assertSame('foobaz1', $arrayIni['bla']['foo']['baz'][0]);
        static::assertSame('foobaz2', $arrayIni['bla']['foo']['baz'][1]);
    }

    #[Test]
    public function fromStringParseSections()
    {
        $ini = <<<ECS
            [production]
            env='production'
            production_key='foo'

            [staging : production]
            env='staging'
            staging_key='bar'

            ECS;
        $arrayIni = $this->reader->fromString($ini);

        static::assertSame('production', $arrayIni['production']['env']);
        static::assertSame('foo', $arrayIni['production']['production_key']);
        static::assertSame('staging', $arrayIni['staging : production']['env']);
        static::assertSame('bar', $arrayIni['staging : production']['staging_key']);
    }

    #[Test]
    public function fromStringWithoutTypes()
    {
        $ini = <<<ECS
            [production]
            name="Bob Smith"
            age=55
            age_str="55"
            is_married=yes
            is_employed=FALSE
            employer=null
            ECS;
        $arrayIni = $this->reader->fromString($ini);

        static::assertSame('Bob Smith', $arrayIni['production']['name']);
        static::assertSame('55', $arrayIni['production']['age']);
        static::assertSame('55', $arrayIni['production']['age_str']);
        static::assertSame('1', $arrayIni['production']['is_married']);
        static::assertSame('', $arrayIni['production']['is_employed']);
        static::assertSame('', $arrayIni['production']['employer']);
    }

    #[Test]
    public function fromStringWithSection()
    {
        $ini = <<<ECS
            [all]
            test= "foo"
            bar[]= "baz"
            bar[]= "foo"

            ECS;

        $arrayIni = $this->reader->fromString($ini);
        static::assertSame('foo', $arrayIni['all']['test']);
        static::assertSame('baz', $arrayIni['all']['bar'][0]);
        static::assertSame('foo', $arrayIni['all']['bar'][1]);
    }

    #[Test]
    public function fromStringWithTypes()
    {
        $ini = <<<ECS
            [production]
            name="Bob Smith"
            age=55
            age_str="55"
            is_married=yes
            is_employed=FALSE
            employer=null
            ECS;
        $reader = $this->reader;
        $reader->setTypedMode(true);
        $arrayIni = $reader->fromString($ini);

        static::assertSame('Bob Smith', $arrayIni['production']['name']);
        static::assertSame(55, $arrayIni['production']['age']);
        static::assertSame('55', $arrayIni['production']['age_str']);
        static::assertTrue($arrayIni['production']['is_married']);
        static::assertFalse($arrayIni['production']['is_employed']);
        static::assertNull($arrayIni['production']['employer']);
    }

    #[Test]
    public function getScannerModeReflectsTheTypedFlag()
    {
        $reader = new Ini();

        static::assertSame(INI_SCANNER_NORMAL, $reader->getScannerMode());

        $reader->setTypedMode(true);

        static::assertSame(INI_SCANNER_TYPED, $reader->getScannerMode());
    }

    #[Test]
    public function invalidIniFile()
    {
        $this->reader = new Ini();
        $this->expectException(Exception\RuntimeException::class);
        $this->reader->fromFile($this->getTestAssetPath('invalid'));
    }

    #[Test]
    public function invalidString()
    {
        $ini = <<<ECS
            test== "foo"

            ECS;
        $this->expectException(Exception\RuntimeException::class);
        $this->reader->fromString($ini);
    }

    /**
     * getTestAssetPath(): defined by AbstractReaderTestCase.
     *
     * @see    AbstractReaderTestCase::getTestAssetPath()
     *
     * @param  string $name
     * @return string
     */
    protected function getTestAssetPath($name)
    {
        return __DIR__ . '/TestAssets/Ini/' . $name . '.ini';
    }

    protected function setUp(): void
    {
        $this->reader = new Ini();
    }
}
