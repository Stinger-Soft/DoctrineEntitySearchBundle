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

namespace StingerSoft\DoctrineEntitySearchBundle\Tests\Integration;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use PHPUnit\Framework\TestCase;
use StingerSoft\EntitySearchBundle\Model\Message\SaveDocumentMessage;
use StingerSoft\EntitySearchBundle\Services\DoctrineListener;
use StingerSoft\EntitySearchBundle\Services\SearchService;
use StingerSoft\DoctrineEntitySearchBundle\Tests\Fixtures\ORM\Beer;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * Checks the wiring of the bundle in a real container
 */
class KernelTest extends TestCase {

	private TestKernel $kernel;

	protected function tearDown(): void {
		$projectDir = $this->kernel->getProjectDir();
		$this->kernel->shutdown();
		(new Filesystem())->remove($projectDir);
		// Symfony registers its handler while booting
		restore_exception_handler();
	}

	private function boot(bool $async = false): ContainerInterface {
		$this->kernel = new TestKernel($async);
		(new Filesystem())->mkdir($this->kernel->getProjectDir());
		$this->kernel->boot();
		$container = $this->kernel->getContainer()->get('test.service_container');
		$em = $container->get(EntityManagerInterface::class);
		(new SchemaTool($em))->createSchema($em->getMetadataFactory()->getAllMetadata());
		return $container;
	}

	private function persistBeer(ContainerInterface $container): Beer {
		$beer = new Beer();
		$beer->setTitle('Hemelinger');
		$em = $container->get(EntityManagerInterface::class);
		$em->persist($beer);
		$em->flush();
		return $beer;
	}

	private function request(string $uri, array $cookies = array()): Response {
		return $this->kernel->handle(Request::create($uri, 'GET', array(), $cookies));
	}

	public function testEntitiesAreIndexedByTheDoctrineListener(): void {
		$container = $this->boot();
		$search = $container->get(SearchService::class);
		$beer = $this->persistBeer($container);
		$this->assertSame(1, $search->getIndexSize());

		$beer->setTitle('Haake Beck');
		$em = $container->get(EntityManagerInterface::class);
		$em->flush();
		$this->assertSame(array('Haake'), array_values($search->autocomplete('Ha')));

		$em->remove($beer);
		$em->flush();
		$this->assertSame(0, $search->getIndexSize());
	}

	public function testRequiredSettersAreCalled(): void {
		$container = $this->boot();
		$this->assertNotNull($container->get(SearchService::class)->getObjectManager());
		$this->assertNotNull($container->get(DoctrineListener::class)->getEventDispatcher());
	}

	public function testAsyncIndexing(): void {
		$container = $this->boot(true);
		$search = $container->get(SearchService::class);
		$this->persistBeer($container);
		$this->assertSame(0, $search->getIndexSize());

		$messages = $container->get('messenger.transport.memory')->get();
		$this->assertCount(1, $messages);
		$envelope = array_values($messages)[0];
		$this->assertInstanceOf(SaveDocumentMessage::class, $envelope->getMessage());
		// What a worker does with it
		$container->get(MessageBusInterface::class)->dispatch($envelope->with(new \Symfony\Component\Messenger\Stamp\ReceivedStamp('memory')));
		$this->assertSame(1, $search->getIndexSize());
	}

	public function testSyncCommand(): void {
		$this->boot();
		$command = new CommandTester((new Application($this->kernel))->find('stinger:search:sync'));
		$command->execute(array('entity' => 'all'));
		$this->assertStringContainsString(Beer::class, $command->getDisplay());
	}

	public function testPages(): void {
		$container = $this->boot();
		$this->persistBeer($container);

		$response = $this->request('/autocomplete.json?term=He');
		$this->assertSame('["Hemelinger"]', $response->getContent());

		$response = $this->request('/search/help.html');
		$this->assertSame(200, $response->getStatusCode(), $response->getContent());
		$this->assertStringContainsString('no help available', $response->getContent());

		$response = $this->request('/search.html?term=Hemelinger');
		$this->assertSame(302, $response->getStatusCode(), $response->getContent());
		$session = $response->headers->getCookies()[0];
		$response = $this->request('/search.html', array($session->getName() => $session->getValue()));
		$this->assertSame(200, $response->getStatusCode(), $response->getContent());
		$this->assertStringContainsString('Hemelinger', $response->getContent());

		// Without a search term
		$response = $this->request('/search.html');
		$this->assertSame(200, $response->getStatusCode(), $response->getContent());
	}
}
