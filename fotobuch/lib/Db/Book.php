<?php

declare(strict_types=1);

namespace OCA\Fotobuch\Db;

use OCA\Fotobuch\Service\BookSettings;
use OCP\AppFramework\Db\Entity;
use OCP\DB\Types;

/**
 * @method string getUserId()
 * @method void setUserId(string $userId)
 * @method string getTitle()
 * @method void setTitle(string $title)
 * @method int getFolderId()
 * @method void setFolderId(int $folderId)
 * @method int|null getCoverFileId()
 * @method void setCoverFileId(?int $coverFileId)
 * @method string getSettings()
 * @method void setSettings(string $settings)
 * @method int getCreatedAt()
 * @method void setCreatedAt(int $createdAt)
 * @method int getUpdatedAt()
 * @method void setUpdatedAt(int $updatedAt)
 */
class Book extends Entity implements \JsonSerializable {
	protected string $userId = '';
	protected string $title = '';
	protected int $folderId = 0;
	protected ?int $coverFileId = null;
	/** JSON, see BookSettings */
	protected string $settings = '';
	protected int $createdAt = 0;
	protected int $updatedAt = 0;

	public function __construct() {
		$this->addType('folderId', Types::BIGINT);
		$this->addType('coverFileId', Types::BIGINT);
		$this->addType('createdAt', Types::BIGINT);
		$this->addType('updatedAt', Types::BIGINT);
	}

	#[\Override]
	public function jsonSerialize(): array {
		return [
			'id' => $this->getId(),
			'title' => $this->getTitle(),
			'folderId' => $this->getFolderId(),
			'coverFileId' => $this->getCoverFileId(),
			// Adds the defaults of settings that did not exist yet when the book was saved
			'settings' => BookSettings::fromInput(json_decode($this->getSettings(), true, flags: JSON_THROW_ON_ERROR))->jsonSerialize(),
			'createdAt' => $this->getCreatedAt(),
			'updatedAt' => $this->getUpdatedAt(),
		];
	}
}
