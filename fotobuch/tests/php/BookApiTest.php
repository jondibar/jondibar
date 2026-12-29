<?php

declare(strict_types=1);

namespace OCA\Fotobuch\Tests;

use OCA\Fotobuch\Controller\BookController;
use OCA\Fotobuch\Db\BookMapper;
use OCA\Fotobuch\Service\BookService;
use OCA\Fotobuch\Service\PhotoService;
use OCP\AppFramework\Http\JSONResponse;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\FilesMetadata\IFilesMetadataManager;
use OCP\IConfig;
use OCP\IRequest;
use OCP\ITagManager;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use OCP\Server;
use OCP\Share\IManager as IShareManager;
use OCP\Share\IShare;
use OCP\SystemTag\ISystemTagManager;
use OCP\SystemTag\ISystemTagObjectMapper;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Sorting, filters and access rules, against real files of two real users
 */
class BookApiTest extends TestCase {
	private const A = 'fotobuch-test-a';
	private const B = 'fotobuch-test-b';

	private static Folder $folder;
	/** @var array<string, File> by name */
	private static array $files = [];
	/** @var array<string, int> */
	private static array $tags = [];

	public static function setUpBeforeClass(): void {
		self::tearDownAfterClass();
		$users = Server::get(IUserManager::class);
		foreach ([self::A, self::B] as $uid) {
			$users->createUser($uid, 'Fotobuch-' . bin2hex(random_bytes(12)));
			// Two hours away from the UTC of the server, to catch mix-ups
			Server::get(IConfig::class)->setUserValue($uid, 'core', 'timezone', 'Europe/Zurich');
		}
		self::login(self::A);

		self::$folder = self::home(self::A)->newFolder('Album');
		$sub = self::$folder->newFolder('Sub');
		//                       name             EXIF date              width height  file date
		self::add(self::$folder, 'b10.jpg', self::jpeg('2026:07:31 23:30:00', 30, 20), '2026-08-05 10:00');
		self::add(self::$folder, 'B9.jpg', self::jpeg('2026:08:01 00:30:00', 20, 30), '2026-08-04 10:00');
		self::add(self::$folder, 'turned.jpg', self::jpeg('2026:07:15 12:00:00', 30, 20, 6), '2026-08-03 10:00');
		self::add(self::$folder, 'square.jpg', self::jpeg('2026:07:15 12:00:00', 20, 20), '2026-08-02 10:00');
		self::add($sub, 'heic.heic', file_get_contents(__DIR__ . '/fixtures/synthetic-portrait.heic'), '2026-08-01 10:00');
		// 22:30 UTC is already the next day in Zurich
		self::add($sub, 'no-exif.jpg', self::jpeg(null, 30, 20), '2026-06-30 22:30');
		self::add(self::$folder, 'broken.jpg', "\xFF\xD8\xFF\xE0broken", '2026-05-01 10:00');
		self::add(self::$folder, 'text.txt', 'no photo', '2026-05-01 10:00');
		self::add(self::$folder, 'drawing.svg', '<svg xmlns="http://www.w3.org/2000/svg"/>', '2026-05-01 10:00');

		$favorites = Server::get(ITagManager::class)->load('files', [], false, self::A);
		$favorites->addToFavorites(self::$files['b10.jpg']->getId());
		$favorites->addToFavorites(self::$files['heic.heic']->getId());

		$tagManager = Server::get(ISystemTagManager::class);
		foreach (['beach' => true, 'hike' => true, 'secret' => false] as $name => $visible) {
			self::$tags[$name] = (int)$tagManager->createTag("fotobuch-test-$name", $visible, $visible)->getId();
		}
		self::$tags['deleted'] = 999999999;
		foreach (['b10.jpg' => 'beach', 'B9.jpg' => 'hike', 'heic.heic' => 'hike', 'turned.jpg' => 'secret'] as $file => $tag) {
			Server::get(ISystemTagObjectMapper::class)->assignTags((string)self::$files[$file]->getId(), 'files', [(string)self::$tags[$tag]]);
		}
	}

	public static function tearDownAfterClass(): void {
		$tagManager = Server::get(ISystemTagManager::class);
		foreach ($tagManager->getAllTags(null, 'fotobuch-test-') as $tag) {
			$tagManager->deleteTags($tag->getId());
		}
		foreach ([self::A, self::B] as $uid) {
			Server::get(IUserManager::class)->get($uid)?->delete();
		}
	}

	protected function tearDown(): void {
		foreach ([self::A, self::B] as $uid) {
			Server::get(BookMapper::class)->deleteByUser($uid);
		}
	}

	// --- Sorting ---

	public static function sortings(): array {
		// Same capture time: square and turned stay in the order of their names, whatever the direction
		return [
			['takenAt', 'asc', ['broken.jpg', 'no-exif.jpg', 'square.jpg', 'turned.jpg', 'b10.jpg', 'heic.heic', 'B9.jpg']],
			['takenAt', 'desc', ['B9.jpg', 'heic.heic', 'b10.jpg', 'square.jpg', 'turned.jpg', 'no-exif.jpg', 'broken.jpg']],
			['name', 'asc', ['B9.jpg', 'b10.jpg', 'broken.jpg', 'heic.heic', 'no-exif.jpg', 'square.jpg', 'turned.jpg']],
			['name', 'desc', ['turned.jpg', 'square.jpg', 'no-exif.jpg', 'heic.heic', 'broken.jpg', 'b10.jpg', 'B9.jpg']],
			['modified', 'asc', ['broken.jpg', 'no-exif.jpg', 'heic.heic', 'square.jpg', 'turned.jpg', 'B9.jpg', 'b10.jpg']],
			['modified', 'desc', ['b10.jpg', 'B9.jpg', 'turned.jpg', 'square.jpg', 'heic.heic', 'no-exif.jpg', 'broken.jpg']],
		];
	}

	#[DataProvider('sortings')]
	public function testSorting(string $sort, string $direction, array $expected): void {
		$this->assertSame($expected, $this->names(['sort' => $sort, 'direction' => $direction]));
	}

	public function testSameNameAndTimeIsOrderedByFileId(): void {
		$twins = self::$folder->newFolder('Twins');
		try {
			$ids = [];
			foreach (['x', 'y', 'z'] as $name) {
				$file = $twins->newFolder($name)->newFile('same.jpg', self::jpeg('2026:01:01 10:00:00', 30, 20));
				$ids[] = $file->getId();
			}
			foreach (['asc', 'desc'] as $direction) {
				$photos = $this->data(self::api(self::A)->previewList($twins->getId(), ['direction' => $direction]));
				$this->assertSame($ids, array_column($photos, 'fileId'));
			}
		} finally {
			$twins->delete();
		}
	}

	// --- Filters ---

	public static function filters(): array {
		$all = ['B9.jpg', 'b10.jpg', 'broken.jpg', 'heic.heic', 'no-exif.jpg', 'square.jpg', 'turned.jpg'];
		return [
			'none' => [[], [], $all],
			'from includes the day' => [['from' => '2026-07-31'], [], ['B9.jpg', 'b10.jpg', 'heic.heic']],
			'to includes the day' => [['to' => '2026-07-31'], [], ['b10.jpg', 'broken.jpg', 'heic.heic', 'no-exif.jpg', 'square.jpg', 'turned.jpg']],
			'one month' => [['from' => '2026-07-01', 'to' => '2026-07-31'], [], ['b10.jpg', 'heic.heic', 'no-exif.jpg', 'square.jpg', 'turned.jpg']],
			'favorites' => [['favorites' => true], [], ['b10.jpg', 'heic.heic']],
			'one tag' => [[], ['beach'], ['b10.jpg']],
			'one of several tags' => [[], ['beach', 'hike'], ['B9.jpg', 'b10.jpg', 'heic.heic']],
			'deleted tag' => [[], ['deleted'], []],
			'deleted next to existing tag' => [[], ['deleted', 'beach'], ['b10.jpg']],
			'tag the user may not see' => [[], ['secret'], []],
			'portrait' => [['orientation' => 'portrait'], [], ['B9.jpg', 'heic.heic', 'turned.jpg']],
			'landscape includes square' => [['orientation' => 'landscape'], [], ['b10.jpg', 'no-exif.jpg', 'square.jpg']],
			'all combined' => [['favorites' => true, 'orientation' => 'portrait', 'from' => '2026-07-31'], ['hike', 'beach'], ['heic.heic']],
			'nothing left' => [['favorites' => true, 'to' => '2020-01-01'], [], []],
		];
	}

	#[DataProvider('filters')]
	public function testFilter(array $filters, array $tags, array $expected): void {
		$filters['tags'] = array_map(static fn (string $name): int => self::$tags[$name], $tags);
		$this->assertSame($expected, $this->names(['sort' => 'name', 'filters' => $filters]));
	}

	public function testWithoutSubfolders(): void {
		$this->assertSame(
			['B9.jpg', 'b10.jpg', 'broken.jpg', 'square.jpg', 'turned.jpg'],
			$this->names(['sort' => 'name', 'recursive' => false]),
		);
	}

	public function testPlaces(): void {
		$rome = [41.8902, 12.4922];
		$folder = self::$folder->newFolder('Trip');
		$put = static fn (string $name, string $content) => $folder->newFile($name, $content);
		try {
			$put('zermatt.jpg', self::jpeg('2026:07:19 10:00:00', 30, 20, 1, [46.0207, 7.7491]));
			$put('rome.jpg', self::jpeg('2026:07:20 10:00:00', 30, 20, 1, $rome));
			$put('milan.jpg', self::jpeg('2026:07:20 07:00:00', 30, 20, 1, [45.4642, 9.19]));
			$put('rio.jpg', self::jpeg('2026:07:22 07:00:00', 30, 20, 1, [-22.9068, -43.1729]));
			$put('rome.heic', file_get_contents(__DIR__ . '/fixtures/synthetic-gps.heic'));
			// Without a position: closer to Milan, closer to Rome, day without any position, camera without reception
			$put('early.jpg', self::jpeg('2026:07:20 08:00:00', 30, 20));
			$favorite = $put('late.jpg', self::jpeg('2026:07:20 23:00:00', 30, 20));
			$put('nowhere.jpg', self::jpeg('2026:07:21 10:00:00', 30, 20));
			$put('zero.jpg', self::jpeg('2026:07:23 10:00:00', 30, 20, 1, [0.0, 0.0]));

			$api = self::api(self::A);
			$id = $folder->getId();
			$list = $this->data($api->places($id));
			$this->assertSame(2, $list['without']);
			// Names depend on the language, the numbers of GeoNames do not
			$ids = ['Zermatt' => 2657928, 'Rome' => 3169070, 'Milan' => 3173435, 'Rio' => 3451190];
			$counts = array_column($list['places'], 'count', 'id');
			ksort($counts);
			$this->assertSame([$ids['Zermatt'] => 1, $ids['Rome'] => 3, $ids['Milan'] => 2, $ids['Rio'] => 1], $counts);
			$this->assertSame([$ids['Rome'], 'IT'], [$list['places'][0]['id'], $list['places'][0]['country']]);

			$names = fn (array $filters): array => array_column(
				$this->data($api->previewList($id, ['sort' => 'name', 'filters' => $filters])), 'name');
			$this->assertSame(['late.jpg', 'rome.heic', 'rome.jpg'], $names(['places' => [$ids['Rome']]]));
			$this->assertSame(['early.jpg', 'late.jpg', 'milan.jpg', 'rome.heic', 'rome.jpg'], $names(['countries' => ['IT']]));
			$this->assertSame(['rio.jpg', 'zermatt.jpg'], $names(['countries' => ['BR'], 'places' => [$ids['Zermatt']]]));
			$this->assertSame([], $names(['countries' => ['DE']]));

			// Another filter must not take away the photo that gives the place
			$favorites = Server::get(ITagManager::class)->load('files', [], false, self::A);
			$favorites->addToFavorites($favorite->getId());
			$this->assertSame(['late.jpg'], $names(['favorites' => true, 'places' => [$ids['Rome']]]));

			$this->assertError(404, 'folder', self::api(self::B)->places($id));
			$this->assertSame(400, $api->places('x')->getStatus());
		} finally {
			$folder->delete();
		}
	}

	public function testSampleKeepsFiltersAndOrder(): void {
		$names = $this->names(['sort' => 'name', 'filters' => ['from' => '2026-07-01'], 'sample' => ['count' => 3, 'seed' => 1]]);
		$this->assertCount(3, $names);
		$allowed = $this->names(['sort' => 'name', 'filters' => ['from' => '2026-07-01']]);
		$this->assertSame($names, array_values(array_intersect($allowed, $names)));
	}

	public function testSampleShowsSeriesOnlyOnce(): void {
		$folder = self::$folder->newFolder('Series');
		try {
			foreach (['00', '08', '16', '40'] as $i => $second) {
				$folder->newFile("$i.jpg", self::jpeg("2026:01:01 10:00:$second", 30, 20));
			}
			$photos = $this->data(self::api(self::A)->previewList($folder->getId(), ['sample' => ['count' => 10, 'seed' => 1]]));
			$this->assertCount(2, $photos);
			$this->assertSame('3.jpg', $photos[1]['name']);
		} finally {
			$folder->delete();
		}
	}

	// --- Values ---

	public function testPhotoValues(): void {
		$photos = array_column($this->data(self::api(self::A)->previewList(self::$folder->getId())), null, 'name');
		$expected = [
			'b10.jpg' => ['2026-07-31T23:30:00', 30, 20],
			'B9.jpg' => ['2026-08-01T00:30:00', 20, 30],
			'turned.jpg' => ['2026-07-15T12:00:00', 20, 30],
			'heic.heic' => ['2026-07-31T23:45:00', 128, 192],
			'no-exif.jpg' => ['2026-07-01T00:30:00', 30, 20],
			'broken.jpg' => ['2026-05-01T12:00:00', null, null],
		];
		foreach ($expected as $name => [$takenAt, $width, $height]) {
			$this->assertSame(
				['fileId' => self::$files[$name]->getId(), 'name' => $name, 'takenAt' => $takenAt, 'width' => $width, 'height' => $height],
				$photos[$name],
			);
		}
	}

	public function testDateInFileName(): void {
		$file = self::$folder->newFile('IMG_20250310_231500.jpg', self::jpeg(null, 30, 20));
		try {
			$photos = array_column($this->data(self::api(self::A)->previewList(self::$folder->getId())), null, 'fileId');
			$this->assertSame('2025-03-10T23:15:00', $photos[$file->getId()]['takenAt']);
		} finally {
			$file->delete();
		}
	}

	public function testFilesThatWereNeverIndexed(): void {
		$before = $this->data(self::api(self::A)->previewList(self::$folder->getId()));
		foreach (self::$files as $file) {
			Server::get(IFilesMetadataManager::class)->deleteMetadata($file->getId());
		}
		$this->assertSame($before, $this->data(self::api(self::A)->previewList(self::$folder->getId())), 'read from the files');
		$this->assertSame($before, $this->data(self::api(self::A)->previewList(self::$folder->getId())), 'read from the database');
	}

	public function testChangedHeicIsReadAgain(): void {
		$file = self::$folder->newFile('changing.heic', 'broken');
		try {
			$read = fn (): array => array_column($this->data(self::api(self::A)->previewList(self::$folder->getId())), null, 'name')['changing.heic'];
			$this->assertNull($read()['width']);
			$file->putContent(file_get_contents(__DIR__ . '/fixtures/synthetic-portrait.heic'));
			$this->assertSame([128, 192, '2026-07-31T23:45:00'], [$read()['width'], $read()['height'], $read()['takenAt']]);
		} finally {
			$file->delete();
		}
	}

	// --- Books ---

	public function testLifeOfABook(): void {
		$api = self::api(self::A);
		$response = $api->create(' Summer ', self::$folder->getId(), null, ['sort' => 'name', 'filters' => ['favorites' => true]]);
		$this->assertSame(201, $response->getStatus());
		$book = $this->data($response);
		$this->assertSame('Summer', $book['title']);
		$this->assertTrue($book['settings']['recursive']);
		$this->assertSame([$book], $this->data($api->index()));
		$this->assertSame($book, $this->data($api->show($book['id'])));
		$this->assertSame(['b10.jpg', 'heic.heic'], array_column($this->data($api->photos($book['id'])), 'name'));

		$cover = self::$files['B9.jpg']->getId();
		$changed = $this->data($api->update($book['id'], 'Autumn', self::$folder->getId(), $cover, ['recursive' => false]));
		$this->assertSame(['Autumn', $cover, false], [$changed['title'], $changed['coverFileId'], $changed['settings']['filters']['favorites']]);
		$this->assertSame($changed, $this->data($api->show($book['id'])));

		$this->assertSame(200, $api->destroy($book['id'])->getStatus());
		$this->assertSame(404, $api->show($book['id'])->getStatus());
		$this->assertTrue(self::home(self::A)->nodeExists('Album/b10.jpg'), 'files stay');
	}

	public function testBookFromVersion10(): void {
		$api = self::api(self::A);
		$id = $this->data($api->create('T', self::$folder->getId()))['id'];
		$mapper = Server::get(BookMapper::class);
		$book = $mapper->find($id, self::A);
		$book->setSettings('{"recursive":true,"sort":"name","direction":"asc","density":"mixed","filters":{"from":null,"to":null,"favorites":false,"tags":[],"orientation":null}}');
		$mapper->update($book);

		$settings = $this->data($api->show($id))['settings'];
		$this->assertArrayHasKey('sample', $settings);
		$this->assertNull($settings['sample']);
		$this->assertSame($settings, $this->data($api->index())[0]['settings']);
		$this->assertCount(7, $this->data($api->photos($id)));
	}

	public function testSummary(): void {
		$api = self::api(self::A);
		$summary = fn (int $id): array => $this->data($api->summary($id));
		$folder = self::$folder->getId();
		$id = $this->data($api->create('T', $folder, null, ['sort' => 'name']))['id'];
		$this->assertSame(['photoCount' => 7, 'coverFileId' => self::$files['B9.jpg']->getId(), 'folderPath' => '/Album'], $summary($id));

		$cover = self::$folder->newFile('cover.jpg', self::jpeg(null, 30, 20));
		$api->update($id, 'T', $folder, $cover->getId(), ['sort' => 'name']);
		$this->assertSame($cover->getId(), $summary($id)['coverFileId']);
		$cover->delete();
		$this->assertSame(self::$files['B9.jpg']->getId(), $summary($id)['coverFileId'], 'falls back to the first photo');
		$this->assertNull($this->data($api->show($id))['coverFileId'], 'same in the book itself');

		$empty = $this->data($api->create('T', $folder, null, ['filters' => ['to' => '1990-01-01']]))['id'];
		$this->assertSame([0, null], [$summary($empty)['photoCount'], $summary($empty)['coverFileId']]);
	}

	public static function invalidBooks(): array {
		return [
			'no title' => [['title' => ' '], 'title'],
			'title is a list' => [['title' => ['x']], 'title'],
			'title too long' => [['title' => str_repeat('ä', 256)], 'title'],
			'folder as text' => [['folderId' => '12'], 'folderId'],
			'cover is no photo' => [['coverFileId' => 'text.txt'], 'coverFileId'],
			'unknown setting' => [['settings' => ['x' => 1]], 'settings.x'],
		];
	}

	#[DataProvider('invalidBooks')]
	public function testInvalidBook(array $change, string $field): void {
		if (isset($change['coverFileId'])) {
			$change['coverFileId'] = self::$folder->get($change['coverFileId'])->getId();
		}
		$response = self::api(self::A)->create(...[...['title' => 'T', 'folderId' => self::$folder->getId()], ...$change]);
		$this->assertSame(400, $response->getStatus());
		$this->assertSame($field, $response->getData()['field']);
		$this->assertSame([], $this->data(self::api(self::A)->index()));
	}

	public function testDeletedFolder(): void {
		$folder = self::home(self::A)->newFolder('Temporary');
		$api = self::api(self::A);
		$id = $folder->getId();
		$book = $this->data($api->create('T', $id));
		$folder->delete();

		$this->assertError(404, 'folder', $api->photos($book['id']));
		$this->assertSame(200, $api->update($book['id'], 'Still renamable', $id)->getStatus());
	}

	// --- Access ---

	public function testOtherUsersBooksDoNotExist(): void {
		$book = $this->data(self::api(self::A)->create('Private', self::$folder->getId()));
		$stranger = self::api(self::B);

		$this->assertSame([], $this->data($stranger->index()));
		$this->assertError(404, 'book', $stranger->show($book['id']));
		$this->assertError(404, 'book', $stranger->photos($book['id']));
		$this->assertError(404, 'book', $stranger->summary($book['id']));
		$this->assertError(404, 'book', $stranger->update($book['id'], 'Mine', self::home(self::B)->getId()));
		$this->assertError(404, 'book', $stranger->destroy($book['id']));
		$this->assertSame($book, $this->data(self::api(self::A)->show($book['id'])));
	}

	public function testOtherUsersFoldersDoNotExist(): void {
		$stranger = self::api(self::B);
		$folderId = self::$folder->getId();

		$this->assertError(404, 'folder', $stranger->previewList($folderId));
		$this->assertError(404, 'folder', $stranger->create('T', $folderId));

		$own = self::home(self::B)->newFolder('Own-' . uniqid())->getId();
		$book = $this->data($stranger->create('T', $own));
		$this->assertError(404, 'folder', $stranger->update($book['id'], 'T', $folderId));
		$this->assertSame(400, $stranger->update($book['id'], 'T', $own, self::$files['b10.jpg']->getId())->getStatus());
		$this->assertSame($book, $this->data($stranger->show($book['id'])));
	}

	public function testSharedFolderUntilTheShareEnds(): void {
		$shares = Server::get(IShareManager::class);
		$share = $shares->newShare()
			->setNode(self::$folder)
			->setShareType(IShare::TYPE_USER)
			->setSharedBy(self::A)
			->setSharedWith(self::B)
			->setPermissions(\OCP\Constants::PERMISSION_READ);
		$share = $shares->createShare($share);
		$shares->acceptShare($share, self::B);

		self::login(self::B);
		$guest = self::api(self::B);
		$book = $this->data($guest->create('Shared', self::$folder->getId(), null, ['sort' => 'name']));
		$this->assertCount(7, $this->data($guest->photos($book['id'])));
		$favorites = $this->data($guest->previewList(self::$folder->getId(), ['filters' => ['favorites' => true]]));
		$this->assertSame([], $favorites, 'favorites are personal');

		$shares->deleteShare($share);
		self::login(self::B);
		$this->assertError(404, 'folder', $guest->photos($book['id']));
		self::login(self::A);
	}

	public function testDeletingAUserDeletesOnlyTheirBooks(): void {
		$uid = 'fotobuch-test-c';
		$user = Server::get(IUserManager::class)->createUser($uid, 'Fotobuch-' . bin2hex(random_bytes(12)));
		$this->assertInstanceOf(IUser::class, $user);
		try {
			self::api($uid)->create('Gone', self::home($uid)->getId());
			self::api(self::A)->create('Stays', self::$folder->getId());
			$this->assertCount(1, Server::get(BookMapper::class)->findAll($uid));
		} finally {
			$user->delete();
		}
		$this->assertCount(0, Server::get(BookMapper::class)->findAll($uid));
		$this->assertCount(1, Server::get(BookMapper::class)->findAll(self::A));
	}

	// --- Helpers ---

	/** Forget everything cached about files, then sign in */
	private static function login(string $uid): void {
		\OC_Util::tearDownFS();
		Server::get(IUserSession::class)->setUser(Server::get(IUserManager::class)->get($uid));
		\OC_Util::setupFS($uid);
	}

	private static function home(string $uid): Folder {
		return Server::get(IRootFolder::class)->getUserFolder($uid);
	}

	private static function api(string $uid): BookController {
		return new BookController(Server::get(IRequest::class), Server::get(BookService::class), Server::get(PhotoService::class), $uid);
	}

	private static function add(Folder $folder, string $name, string $content, string $modified): void {
		$file = $folder->newFile($name, $content);
		$file->touch((new \DateTimeImmutable($modified, new \DateTimeZone('UTC')))->getTimestamp());
		// As in daily use, where the background scan has seen the final file date
		Server::get(IFilesMetadataManager::class)->refreshMetadata($file);
		if ($file->getMimeType() !== 'text/plain' && $file->getMimeType() !== 'image/svg+xml') {
			self::$files[$name] = $file;
		}
	}

	private static function jpeg(?string $date, int $width, int $height, int $orientation = 1, ?array $position = null): string {
		ob_start();
		imagejpeg(imagecreatetruecolor($width, $height));
		$jpeg = ob_get_clean();
		return $date === null ? $jpeg : substr($jpeg, 0, 2) . exif($date, $orientation, $position) . substr($jpeg, 2);
	}

	/** What the browser would see */
	private function data(JSONResponse $response): array {
		$this->assertLessThan(300, $response->getStatus(), $response->render());
		return json_decode($response->render(), true);
	}

	private function names(array $settings): array {
		return array_column($this->data(self::api(self::A)->previewList(self::$folder->getId(), $settings)), 'name');
	}

	private function assertError(int $status, string $error, JSONResponse $response): void {
		$this->assertSame([$status, ['error' => $error]], [$response->getStatus(), $response->getData()]);
	}
}
