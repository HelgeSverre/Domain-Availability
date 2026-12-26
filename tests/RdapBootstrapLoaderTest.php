<?php

namespace Helge\Tests;

use Helge\Loader\RdapBootstrapLoader;
use PHPUnit\Framework\TestCase;

class RdapBootstrapLoaderTest extends TestCase
{
    public function testLoadsBundledRdapBootstrap()
    {
        $loader = new RdapBootstrapLoader();
        $endpoints = $loader->load();

        $this->assertIsArray($endpoints);
        $this->assertGreaterThan(1000, count($endpoints));
        $this->assertArrayHasKey('com', $endpoints);
        $this->assertArrayHasKey('dev', $endpoints);
        $this->assertArrayHasKey('ai', $endpoints);
        $this->assertStringEndsWith('/', $endpoints['com']);
    }

    public function testReturnsFalseForMissingFile()
    {
        $loader = new RdapBootstrapLoader('src/data/does_not_exist.json');
        $this->assertFalse($loader->load());
    }

    public function testGetAndSetPath()
    {
        $loader = new RdapBootstrapLoader('src/data/rdap.json');
        $this->assertEquals('src/data/rdap.json', $loader->getPath());

        $loader->setPath('src/data/other.json');
        $this->assertEquals('src/data/other.json', $loader->getPath());
    }
}
