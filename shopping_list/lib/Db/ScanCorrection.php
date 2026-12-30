<?php

declare(strict_types=1);

namespace OCA\Shopping_List\Db;

use JsonSerializable;
use OCP\AppFramework\Db\Entity;

/**
 * A name misread off a photo of a list, and what it was meant to be. It
 * belongs to the list and doesn't record who corrected it.
 *
 * @method int getListId()
 * @method void setListId(int $listId)
 * @method string getReadKey()
 * @method void setReadKey(string $readKey)
 * @method string getReadAs()
 * @method void setReadAs(string $readAs)
 * @method string getMeant()
 * @method void setMeant(string $meant)
 * @method \DateTime getUpdatedAt()
 * @method void setUpdatedAt(\DateTime $updatedAt)
 */
class ScanCorrection extends Entity implements JsonSerializable {
	protected $listId;
	protected $readKey;
	protected $readAs;
	protected $meant;
	protected $updatedAt;

	public function __construct() {
		$this->addType('id', 'integer');
		$this->addType('listId', 'integer');
		$this->addType('updatedAt', 'datetime');
	}

	public function jsonSerialize(): array {
		return ['read' => $this->readAs, 'meant' => $this->meant];
	}
}
