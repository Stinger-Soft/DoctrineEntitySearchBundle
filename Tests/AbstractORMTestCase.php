<?php
declare(strict_types=1);

/*
 * This file is part of the Stinger Doctrine Entity Search package.
 *
 * (c) Oliver Kotte <oliver.kotte@stinger-soft.net>
 * (c) Florian Meyer <florian.meyer@stinger-soft.net>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace StingerSoft\DoctrineEntitySearchBundle\Tests;

use Doctrine\Common\EventManager;
use Doctrine\DBAL\DriverManager;
use Doctrine\ORM\Configuration;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\Mapping\Driver\AttributeDriver;
use Doctrine\ORM\Mapping\Driver\SimplifiedXmlDriver;
use Doctrine\ORM\Tools\SchemaTool;
use Doctrine\Persistence\Mapping\Driver\MappingDriverChain;
use PHPUnit\Framework\TestCase;

/**
 * Provides an entity manager on an sqlite database in memory
 */
abstract class AbstractORMTestCase extends TestCase {

	protected ?EntityManager $em = null;

	/**
	 * Get a list of used fixture classes
	 *
	 * @return class-string[]
	 */
	abstract protected function getUsedEntityFixtures(): array;

	protected function createEntityManager(?EventManager $eventManager = null): EntityManager {
		$config = new Configuration();
		$driver = new MappingDriverChain();
		$driver->addDriver(new AttributeDriver(array(__DIR__ . '/Fixtures')), 'StingerSoft\DoctrineEntitySearchBundle\Tests');
		$driver->addDriver(new SimplifiedXmlDriver(array(
			dirname(__DIR__) . '/Resources/config/doctrine' => 'StingerSoft\DoctrineEntitySearchBundle\Entity'
		)), 'StingerSoft\DoctrineEntitySearchBundle\Entity');
		$config->setMetadataDriverImpl($driver);
		$config->setProxyDir(sys_get_temp_dir() . '/stinger-doctrine-entity-search-bundle');
		$config->setProxyNamespace('Proxy');
		$config->setAutoGenerateProxyClasses(true);
		if(PHP_VERSION_ID >= 80400) {
			$config->enableNativeLazyObjects(true);
		}
		$connection = DriverManager::getConnection(array(
			'driver' => 'pdo_sqlite',
			'memory' => true
		));
		$this->em = new EntityManager($connection, $config, $eventManager);
		$schemaTool = new SchemaTool($this->em);
		$schemaTool->createSchema(array_map($this->em->getClassMetadata(...), $this->getUsedEntityFixtures()));
		return $this->em;
	}
}
