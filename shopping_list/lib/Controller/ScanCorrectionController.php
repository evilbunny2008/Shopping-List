<?php

declare(strict_types=1);

namespace OCA\Shopping_List\Controller;

use OCA\Shopping_List\Service\NoPermissionException;
use OCA\Shopping_List\Service\NotFoundException;
use OCA\Shopping_List\Service\ScanCorrectionService;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\DataResponse;
use OCP\AppFramework\OCSController;
use OCP\IRequest;

/** The corrections of misread names that people have shared with a list. */
class ScanCorrectionController extends OCSController {
	public function __construct(
		string $appName,
		IRequest $request,
		private ScanCorrectionService $service,
		private string $userId,
	) {
		parent::__construct($appName, $request);
	}

	#[NoAdminRequired]
	public function index(int $listId): DataResponse {
		return $this->respond(fn () => $this->service->findAll($listId, $this->userId));
	}

	/**
	 * @param array<mixed> $corrections to keep, as {read, meant}, newest first
	 * @param array<mixed> $forgotten misread names to drop the corrections of
	 */
	#[NoAdminRequired]
	public function save(int $listId, array $corrections = [], array $forgotten = []): DataResponse {
		return $this->respond(fn () => $this->service->save($listId, $corrections, $forgotten, $this->userId));
	}

	/** Forgets all of them, for everyone on the list. */
	#[NoAdminRequired]
	public function clear(int $listId): DataResponse {
		return $this->respond(fn () => $this->service->clear($listId, $this->userId));
	}

	private function respond(callable $action): DataResponse {
		try {
			return new DataResponse($action());
		} catch (NotFoundException $e) {
			return new DataResponse(['message' => $e->getMessage()], Http::STATUS_NOT_FOUND);
		} catch (NoPermissionException $e) {
			return new DataResponse(['message' => $e->getMessage()], Http::STATUS_FORBIDDEN);
		}
	}
}
