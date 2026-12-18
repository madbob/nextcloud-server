<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\DAV\Tests\unit\CardDAV;

use OCA\DAV\CardDAV\Card;
use OCA\DAV\CardDAV\Plugin;
use PHPUnit\Framework\MockObject\MockObject;
use Sabre\CardDAV\Xml\Request\AddressBookQueryReport;
use Sabre\DAV\INode;
use Sabre\DAV\Server;
use Sabre\DAV\Tree;
use Sabre\HTTP\ResponseInterface;
use Test\TestCase;

class PluginTest extends TestCase {
	private const string ADDRESSBOOK_URI = 'addressbooks/users/user1/contacts';

	private Server&MockObject $server;
	private Plugin $plugin;

	protected function setUp(): void {
		parent::setUp();

		$this->server = $this->createMock(Server::class);
		$this->server->tree = $this->createMock(Tree::class);
		$this->server->httpResponse = $this->createMock(ResponseInterface::class);
		$this->server->method('getRequestUri')
			->willReturn(self::ADDRESSBOOK_URI);
		$this->server->method('getHTTPPrefer')
			->willReturn(['return' => null]);

		$this->plugin = new Plugin();
		self::invokePrivate($this->plugin, 'server', [$this->server]);
	}

	private function createCard(string $name): Card&MockObject {
		$card = $this->createMock(Card::class);
		$card->method('getName')
			->willReturn($name);
		$card->method('get')
			->willReturn("BEGIN:VCARD\r\nVERSION:3.0\r\nFN:$name\r\nEND:VCARD\r\n");
		return $card;
	}

	public function testAddressbookQueryReportPreloadsCardProperties(): void {
		$this->server->method('getHTTPDepth')
			->willReturn(1);
		$this->server->tree->method('getChildren')
			->with(self::ADDRESSBOOK_URI)
			->willReturn([
				$this->createCard('card1.vcf'),
				$this->createMock(INode::class),
				$this->createCard('card2.vcf'),
			]);

		$report = new AddressBookQueryReport();
		$report->properties = ['{DAV:}getetag', '{abc}def'];
		$report->filters = [];
		$report->test = 'anyof';
		$report->contentType = 'text/vcard';
		$report->version = '3.0';

		$expectedHrefs = [
			self::ADDRESSBOOK_URI . '/card1.vcf',
			self::ADDRESSBOOK_URI . '/card2.vcf',
		];

		$preloaded = false;
		$this->server->expects($this->once())
			->method('emit')
			->with('preloadCardProperties', [$expectedHrefs, $report->properties])
			->willReturnCallback(function () use (&$preloaded): bool {
				$preloaded = true;
				return true;
			});

		$fetchedHrefs = [];
		$this->server->method('getPropertiesForPath')
			->willReturnCallback(function (string $href) use (&$preloaded, &$fetchedHrefs): array {
				$this->assertTrue($preloaded, 'Properties must be preloaded before being fetched');
				$fetchedHrefs[] = $href;
				return [[200 => [], 'href' => $href]];
			});

		self::invokePrivate($this->plugin, 'addressbookQueryReport', [$report]);

		$this->assertEquals($expectedHrefs, $fetchedHrefs);
	}
}
