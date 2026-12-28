<?php

/*
 * This file is part of the Stinger Doctrine Entity Search package.
 *
 * (c) Oliver Kotte <oliver.kotte@stinger-soft.net>
 * (c) Florian Meyer <florian.meyer@stinger-soft.net>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace StingerSoft\DoctrineEntitySearchBundle\Tests\Services;

use Doctrine\ORM\EntityManager;
use Knp\Component\Pager\ArgumentAccess\ArgumentAccessInterface;
use Knp\Component\Pager\Paginator;
use StingerSoft\DoctrineEntitySearchBundle\Entity\Document;
use StingerSoft\DoctrineEntitySearchBundle\Entity\Field;
use StingerSoft\EntitySearchBundle\Model\Query;
use StingerSoft\EntitySearchBundle\Model\Result\FacetSetAdapter;
use StingerSoft\EntitySearchBundle\Services\SearchService;
use StingerSoft\DoctrineEntitySearchBundle\Tests\AbstractORMTestCase;
use StingerSoft\DoctrineEntitySearchBundle\Tests\Fixtures\ORM\Beer;
use StingerSoft\DoctrineEntitySearchBundle\Tests\Fixtures\ORM\Car;
use Symfony\Component\EventDispatcher\EventDispatcher;

class SearchServiceTest extends AbstractORMTestCase {

	protected int $indexCount = 0;

	/**
	 *
	 * {@inheritDoc}
	 *
	 * @see PHPUnit_Framework_TestCase::setUp()
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->createEntityManager();
		$this->indexCount = 0;
	}

	/**
	 *
	 * @return \StingerSoft\DoctrineEntitySearchBundle\Services\SearchService
	 */
	protected function getSearchService(?EntityManager $em = null): SearchService {
		$service = new \StingerSoft\DoctrineEntitySearchBundle\Services\SearchService(new Paginator(new EventDispatcher(), $this->createStub(ArgumentAccessInterface::class)));
		$service->setObjectManager($em ?? $this->createEntityManager());
		return $service;
	}


	protected function indexBeer(SearchService $service, $title = 'Hemelinger'): array {
		$beer = new Beer();
		$beer->setTitle($title);
		$this->em->persist($beer);
		$this->em->flush();

		$document = $service->createEmptyDocumentFromEntity($beer);
		$this->assertEquals($this->indexCount, $service->getIndexSize());
		$beer->indexEntity($document);
		$service->saveDocument($document);
		$this->em->flush();
		$this->assertEquals(++$this->indexCount, $service->getIndexSize());
		return array(
			$beer,
			$document
		);
	}

	public function testSaveDocument(): void {
		$service = $this->getSearchService($this->em);
		$this->indexBeer($service);
		$service->clearIndex();
		$this->assertEquals(0, $service->getIndexSize());
	}

	public function testSaveDocumentComposite(): void {
		$car = new Car('S500', 2016);
		$this->em->persist($car);
		$this->em->flush();

		$service = $this->getSearchService($this->em);
		$document = $service->createEmptyDocumentFromEntity($car);
		$this->assertEquals(0, $service->getIndexSize());
		$service->saveDocument($document);
		$this->em->flush();

		$this->assertEquals(1, $service->getIndexSize());

		$service->clearIndex();
		$this->assertEquals(0, $service->getIndexSize());
	}

	public function testRemoveDocument(): void {
		$service = $this->getSearchService($this->em);
		$result = $this->indexBeer($service);

		$service->removeDocument($result[1]);
		$this->em->flush();
		$this->assertEquals(0, $service->getIndexSize());
	}

	public function testAutocompletion(): void {
		$service = $this->getSearchService($this->em);
		$result = $this->indexBeer($service);

		$suggests = $service->autocomplete('He');
		$this->assertCount(1, $suggests);
		$this->assertContains($result[0]->getTitle(), $suggests);
	}

	public function testSearch(): void {
		$service = $this->getSearchService($this->em);
		$this->indexBeer($service);
		$this->indexBeer($service, 'Haake Beck');
		$this->indexBeer($service, 'Haake Beck');
		$this->indexBeer($service, 'Haake Beck Kräusen');
		$query = new Query('Beck');
		$result = $service->search($query);
		$this->assertCount(3, $result->getResults());

		/**
		 * @var FacetSetAdapter $facets
		 */
		$facets = $result->getFacets();
		$titleFacets = $facets->getFacet(\StingerSoft\EntitySearchBundle\Model\Document::FIELD_TITLE);
		$this->assertCount(2, $titleFacets);
		$this->assertArrayHasKey('Haake Beck', $titleFacets);
		$this->assertArrayHasKey('Haake Beck Kräusen', $titleFacets);
		$this->assertEquals(2, $titleFacets['Haake Beck']['count']);
		$this->assertEquals(1, $titleFacets['Haake Beck Kräusen']['count']);
		$typeFacets = $facets->getFacet(\StingerSoft\EntitySearchBundle\Model\Document::FIELD_TYPE);
		$this->assertCount(1, $typeFacets);

	}

	/**
	 *
	 * {@inheritDoc}
	 *
	 * @see \StingerSoft\EntitySearchBundle\Tests\AbstractTestCase::getUsedEntityFixtures()
	 */
	public function testSearchWithFacets(): void {
		$service = $this->getSearchService($this->em);
		$this->indexBeer($service, 'Haake Beck');
		$this->indexBeer($service, 'Haake Beck Kräusen');
		$facets = array(\StingerSoft\EntitySearchBundle\Model\Document::FIELD_TYPE => array(Car::class));
		$this->assertCount(0, $service->search(new Query('Beck', $facets))->getResults());
		$facets = array(\StingerSoft\EntitySearchBundle\Model\Document::FIELD_TYPE => array(Beer::class));
		$this->assertCount(2, $service->search(new Query('Beck', $facets))->getResults());
		$this->assertCount(1, $service->search(new Query('Beck', $facets))->getResults(1, 1));
	}

	public function testExcerpt(): void {
		$service = $this->getSearchService($this->em);
		$document = $service->createEmptyDocumentFromEntity($this->indexBeer($service)[0]);
		$this->assertNull($service->search(new Query('Hem'))->getExcerpt($document));
		$document->addField(\StingerSoft\EntitySearchBundle\Model\Document::FIELD_CONTENT, 'A Hemelinger please');
		$this->assertStringContainsString('<em>Hemelinger</em>', $service->search(new Query('Hemelinger'))->getExcerpt($document));
		$this->assertStringContainsString('A Hemelinger', $service->search(new Query())->getExcerpt($document));
	}

	protected function getUsedEntityFixtures(): array {
		return array(
			Beer::class,
			Car::class,
			Document::class,
			Field::class,
		);
	}
}
