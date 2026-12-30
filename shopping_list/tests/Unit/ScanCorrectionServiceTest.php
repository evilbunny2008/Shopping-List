<?php

declare(strict_types=1);

namespace OCA\Shopping_List\Tests\Unit;

use OCA\Shopping_List\Db\ScanCorrection;
use OCA\Shopping_List\Db\ScanCorrectionMapper;
use OCA\Shopping_List\Service\ListService;
use OCA\Shopping_List\Service\NoPermissionException;
use OCA\Shopping_List\Service\ScanCorrectionService;
use OCP\DB\Exception as DbException;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class ScanCorrectionServiceTest extends TestCase {
	private ScanCorrectionMapper&MockObject $mapper;
	private ListService&MockObject $lists;
	private ScanCorrectionService $service;
	/** @var array<string, ScanCorrection> what the mapper has, oldest first */
	private array $stored = [];

	protected function setUp(): void {
		$this->mapper = $this->createMock(ScanCorrectionMapper::class);
		$this->mapper->method('findForList')->willReturnCallback(fn (int $list, string $key) => $this->stored[$key] ?? null);
		$this->mapper->method('findByList')->willReturnCallback(fn () => array_reverse(array_values($this->stored)));
		$this->mapper->method('delete')->willReturnCallback(function (ScanCorrection $c) {
			unset($this->stored[$c->getReadKey()]);
			return $c;
		});
		$this->mapper->method('update')->willReturnCallback(function (ScanCorrection $c) {
			unset($this->stored[$c->getReadKey()]);
			return $this->stored[$c->getReadKey()] = $c;
		});
		$this->lists = $this->createMock(ListService::class);
		$this->service = new ScanCorrectionService($this->mapper, $this->lists);
	}

	private function storing(): void {
		$this->mapper->method('insert')->willReturnCallback(fn (ScanCorrection $c) => $this->stored[$c->getReadKey()] = $c);
	}

	private function saved(): array {
		return array_map(fn (ScanCorrection $c) => $c->jsonSerialize(), $this->service->findAll(5, 'alice'));
	}

	public function testKeepsCorrectionsNewestFirst(): void {
		$this->storing();
		$this->service->save(5, [['read' => ' Bego Cheese ', 'meant' => 'Bega Cheese']], [], 'alice');
		$this->service->save(5, [['read' => 'Lasagno', 'meant' => 'Lasagna'], ['read' => 'Mikl', 'meant' => 'Milk']], [], 'alice');
		self::assertSame([
			['read' => 'Lasagno', 'meant' => 'Lasagna'],
			['read' => 'Mikl', 'meant' => 'Milk'],
			['read' => 'Bego Cheese', 'meant' => 'Bega Cheese'],
		], $this->saved());
	}

	public function testANewCorrectionOfTheSameMisreadingReplacesTheOld(): void {
		$this->storing();
		$this->service->save(5, [['read' => 'Bego Cheese', 'meant' => 'Bega Cheese']], [], 'alice');
		$this->service->save(5, [['read' => 'bego cheese', 'meant' => 'Begum Cheese']], [], 'bob');
		self::assertSame([['read' => 'bego cheese', 'meant' => 'Begum Cheese']], $this->saved());
	}

	public function testForgetsBeforeItLearns(): void {
		$this->storing();
		$this->service->save(5, [['read' => 'Lasagno', 'meant' => 'Lasagna'], ['read' => 'Mikl', 'meant' => 'Milk']], [], 'alice');
		$this->service->save(5, [['read' => 'Mikl', 'meant' => 'Mix']], ['LASAGNO', 'mikl', 'never seen'], 'alice');
		self::assertSame([['read' => 'Mikl', 'meant' => 'Mix']], $this->saved());
	}

	public function testPassesOverWhatIsNotACorrection(): void {
		$this->storing();
		$this->service->save(5, [
			'text', null, ['read' => 'Mikl'], ['read' => ['Mikl'], 'meant' => 'Milk'], ['read' => ' ', 'meant' => 'Milk'],
			['read' => str_repeat('é', 300), 'meant' => 'Milk'],
		], [null, ['x']], 'alice');
		self::assertSame([['read' => str_repeat('é', 255), 'meant' => 'Milk']], $this->saved());
	}

	public function testTheOldestGoWhenThereAreTooMany(): void {
		$this->storing();
		$batch = fn (string $prefix, int $count) => array_map(fn (int $i) => ['read' => $prefix . $i, 'meant' => 'Milk'], range(1, $count));
		$this->service->save(5, $batch('old', ScanCorrectionService::MAX_PER_LIST), [], 'alice');
		$this->service->save(5, $batch('new', 3), [], 'alice');
		$reads = array_column($this->saved(), 'read');
		self::assertCount(ScanCorrectionService::MAX_PER_LIST, $reads);
		self::assertSame(['new1', 'new2', 'new3', 'old1'], array_slice($reads, 0, 4));
		self::assertNotContains('old200', $reads);
	}

	public function testTwoPeopleCorrectingTheSameNameAtOnceIsNoError(): void {
		$duplicate = $this->createMock(DbException::class);
		$duplicate->method('getReason')->willReturn(DbException::REASON_UNIQUE_CONSTRAINT_VIOLATION);
		$this->mapper->expects(self::once())->method('insert')->willThrowException($duplicate);
		$this->service->save(5, [['read' => 'Mikl', 'meant' => 'Milk']], [], 'alice');
	}

	public function testOnlyThoseWhoCanEditTheListGetAnywhere(): void {
		$this->lists->method('assertWriteAccess')->with(5, 'eve')->willThrowException(new NoPermissionException('No write access'));
		$this->mapper->expects(self::never())->method('findByList');
		$this->mapper->expects(self::never())->method('insert');
		$this->mapper->expects(self::never())->method('deleteByList');
		$refused = 0;
		foreach ([
			fn () => $this->service->findAll(5, 'eve'),
			fn () => $this->service->save(5, [['read' => 'Mikl', 'meant' => 'Milk']], ['Mikl'], 'eve'),
			fn () => $this->service->clear(5, 'eve'),
		] as $try) {
			try {
				$try();
			} catch (NoPermissionException) {
				$refused++;
			}
		}
		self::assertSame(3, $refused);
	}
}
