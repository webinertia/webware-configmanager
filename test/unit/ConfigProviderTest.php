<?php

declare(strict_types=1);

namespace WebwareTest\ConfigManager;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Webware\ConfigManager\ConfigProvider;
use Webware\ConfigManager\Container\ProviderFactory;
use Webware\ConfigManager\Container\ReaderPluginManager;
use Webware\ConfigManager\Container\ReaderPluginManagerFactory;
use Webware\ConfigManager\Container\WriterPluginManager;
use Webware\ConfigManager\Container\WriterPluginManagerFactory;
use Webware\ConfigManager\Reader;
use Webware\ConfigManager\Writer;

#[CoversClass(ConfigProvider::class)]
final class ConfigProviderTest extends TestCase
{
    #[Test]
    public function dependenciesRegisterTheServiceManagerBackedPluginManagers(): void
    {
        $expected = [
            'abstract_factories' => [],
            'factories'          => [
                ReaderPluginManager::class => ReaderPluginManagerFactory::class,
                WriterPluginManager::class => WriterPluginManagerFactory::class,
            ],
        ];

        static::assertSame($expected, new ConfigProvider()->getDependencies());
    }

    #[Test]
    public function theAbstractConfigFactoryIsNotRegisteredByDefault(): void
    {
        // The entry is present but commented out. Registering an abstract factory makes
        // it run for every name without an explicit factory, so it stays an opt-in that
        // a consumer enables deliberately.
        static::assertSame([], new ConfigProvider()->getDependencies()['abstract_factories']);
    }

    #[Test]
    public function theInvocationWrapsTheDependenciesUnderTheirKey(): void
    {
        $provider = new ConfigProvider();

        static::assertSame(
            [
                'dependencies'             => $provider->getDependencies(),
                ReaderPluginManager::class => $provider->getReaderDependencies(),
                WriterPluginManager::class => $provider->getWriterDependencies(),
            ],
            $provider(),
        );
    }

    #[Test]
    public function theReaderDependenciesRegisterEveryReaderUnderItsFileExtensions(): void
    {
        static::assertSame(
            [
                'aliases'   => [
                    'ini'        => Reader\Ini::class,
                    'json'       => Reader\Json::class,
                    'xml'        => Reader\Xml::class,
                    'yaml'       => Reader\Yaml::class,
                    'yml'        => Reader\Yaml::class,
                    'properties' => Reader\JavaProperties::class,
                ],
                'factories' => [
                    Reader\Ini::class            => ProviderFactory::class,
                    Reader\Json::class           => ProviderFactory::class,
                    Reader\Xml::class            => ProviderFactory::class,
                    Reader\Yaml::class           => ProviderFactory::class,
                    Reader\JavaProperties::class => ProviderFactory::class,
                ],
            ],
            new ConfigProvider()->getReaderDependencies(),
        );
    }

    #[Test]
    public function theWriterDependenciesRegisterEveryWriterUnderItsFileExtensions(): void
    {
        static::assertSame(
            [
                'aliases'   => [
                    'php'  => Writer\PhpArray::class,
                    'ini'  => Writer\Ini::class,
                    'json' => Writer\Json::class,
                    'xml'  => Writer\Xml::class,
                    'yaml' => Writer\Yaml::class,
                    'yml'  => Writer\Yaml::class,
                ],
                'factories' => [
                    Writer\Ini::class            => ProviderFactory::class,
                    Writer\JavaProperties::class => ProviderFactory::class,
                    Writer\Json::class           => ProviderFactory::class,
                    Writer\PhpArray::class       => ProviderFactory::class,
                    Writer\Xml::class            => ProviderFactory::class,
                    Writer\Yaml::class           => ProviderFactory::class,
                ],
            ],
            new ConfigProvider()->getWriterDependencies(),
        );
    }
}
