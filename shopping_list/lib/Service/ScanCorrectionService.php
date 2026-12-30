<?php

declare(strict_types=1);

namespace OCA\Shopping_List\Service;

use DateTime;
use OCA\Shopping_List\Db\ScanCorrection;
use OCA\Shopping_List\Db\ScanCorrectionMapper;
use OCP\DB\Exception as DbException;

/**
 * What the people on a list have put right in photos of it, for a client to
 * offer when the same handwriting is misread again. Only what a user chose to
 * share gets here; the client keeps the rest to itself. Everyone who can edit
 * the list can read, add to and clear it.
 */
class ScanCorrectionService {
	/** The oldest go beyond this. */
	public const MAX_PER_LIST = 200;
	private const NAME_LENGTH = 255;

	public function __construct(
		private ScanCorrectionMapper $corrections,
		private ListService $lists,
	) {
	}

	/**
	 * @return ScanCorrection[] newest first
	 * @throws NotFoundException
	 * @throws NoPermissionException
	 */
	public function findAll(int $listId, string $userId): array {
		$this->lists->assertWriteAccess($listId, $userId);
		return $this->corrections->findByList($listId);
	}

	/**
	 * Drop the corrections of the names in $forgotten, which turned out to be
	 * read right, then keep $learnt. A misreading corrected before takes the
	 * new correction. Entries that aren't a pair of names are passed over.
	 *
	 * @param array<mixed> $learnt of ['read' => string, 'meant' => string], newest first
	 * @param array<mixed> $forgotten of misread names
	 * @throws NotFoundException
	 * @throws NoPermissionException
	 */
	public function save(int $listId, array $learnt, array $forgotten, string $userId): void {
		$this->lists->assertWriteAccess($listId, $userId);

		foreach (array_slice($forgotten, 0, self::MAX_PER_LIST) as $read) {
			$known = is_string($read) ? $this->corrections->findForList($listId, ItemImageService::nameKey($read)) : null;
			if ($known !== null) {
				$this->corrections->delete($known);
			}
		}
		// Saved oldest first, as rows of the same second are listed by id
		foreach (array_reverse(array_slice($learnt, 0, self::MAX_PER_LIST)) as $correction) {
			$read = $this->name($correction, 'read');
			$meant = $this->name($correction, 'meant');
			if ($read !== '' && $meant !== '') {
				$this->put($listId, $read, $meant);
			}
		}
		foreach (array_slice($this->corrections->findByList($listId), self::MAX_PER_LIST) as $oldest) {
			$this->corrections->delete($oldest);
		}
	}

	/**
	 * @throws NotFoundException
	 * @throws NoPermissionException
	 */
	public function clear(int $listId, string $userId): void {
		$this->lists->assertWriteAccess($listId, $userId);
		$this->corrections->deleteByList($listId);
	}

	private function name(mixed $correction, string $field): string {
		$name = is_array($correction) ? ($correction[$field] ?? null) : null;
		return is_string($name) ? mb_substr(trim($name), 0, self::NAME_LENGTH) : '';
	}

	private function put(int $listId, string $read, string $meant): void {
		$key = ItemImageService::nameKey($read);
		$known = $this->corrections->findForList($listId, $key);
		$correction = $known ?? new ScanCorrection();
		$correction->setListId($listId);
		$correction->setReadKey($key);
		$correction->setReadAs($read);
		$correction->setMeant($meant);
		$correction->setUpdatedAt(new DateTime());
		if ($known !== null) {
			$this->corrections->update($correction);
			return;
		}
		try {
			$this->corrections->insert($correction);
		} catch (DbException $e) {
			// Somebody else corrected the same name at the same moment, and theirs will do.
			if ($e->getReason() !== DbException::REASON_UNIQUE_CONSTRAINT_VIOLATION) {
				throw $e;
			}
		}
	}
}
