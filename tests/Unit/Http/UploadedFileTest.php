<?php

declare(strict_types=1);

namespace Pair\Tests\Unit\Http;

use Pair\Contracts\FileStorageInterface;
use Pair\Exceptions\ErrorCodes;
use Pair\Exceptions\PairException;
use Pair\Http\UploadedFile;
use Pair\Services\AmazonS3;
use Pair\Tests\Support\TestCase;

/**
 * Covers uploaded file metadata normalization and local storage behavior.
 */
class UploadedFileTest extends TestCase {

	/** Fileinfo must detect the actual content even without the legacy MIME helper. */
	public function testFileinfoObject(): void {

		if (!extension_loaded('fileinfo')) {
			$this->markTestSkipped('Requires fileinfo.');
		}

		$source = $this->createTemporaryUploadSource($this->pngBytes());
		try {
			$command = [
				PHP_BINARY, '-d', 'disable_functions=mime_content_type', '-r',
				'require "vendor/autoload.php"; echo \Pair\Http\UploadedFile::fromLocalFile($argv[1], "photo.txt", "text/plain")->mediaType();',
				$source
			];
			$process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, dirname(__DIR__, 3));
			$this->assertIsResource($process);
			$type = stream_get_contents($pipes[1]);
			$error = stream_get_contents($pipes[2]);
			fclose($pipes[1]);
			fclose($pipes[2]);
			$this->assertSame(0, proc_close($process), $error);
			$this->assertSame('image/png', $type);
		} finally {
			unlink($source);
		}

	}

	/**
	 * Verify trusted local files expose normalized metadata and can be moved to a safe filename.
	 */
	public function testFromLocalFileExposesMetadataAndMovesFile(): void {

		$contents = $this->pngBytes();
		$source = $this->createTemporaryUploadSource($contents);
		$destinationDirectory = TEMP_PATH . 'uploaded-file-test';
		$this->removeDirectory($destinationDirectory);

		$upload = UploadedFile::fromLocalFile($source, '../Résumé Image.PNG', 'image/png', 'avatar');
		$checksum = $upload->checksum();
		$destination = $upload->moveTo($destinationDirectory);

		$this->assertSame('avatar', $upload->fieldName());
		$this->assertSame('../Résumé Image.PNG', $upload->clientFilename());
		$this->assertSame('resume-image.png', $upload->safeClientFilename());
		$this->assertSame('png', $upload->extension());
		$this->assertSame('image', $upload->mediaCategory());
		$this->assertSame(md5($contents), $checksum);
		$this->assertSame($destinationDirectory . DIRECTORY_SEPARATOR . 'resume-image.png', $destination);
		$this->assertFileExists($destination);
		$this->assertSame($contents, file_get_contents($destination));

	}

	/**
	 * Verify local moves avoid overwriting existing files unless explicitly requested.
	 */
	public function testMoveToCreatesUniqueFilenameWhenDestinationExists(): void {

		$destinationDirectory = TEMP_PATH . 'uploaded-file-existing-test';
		$this->removeDirectory($destinationDirectory);

		if (!is_dir($destinationDirectory)) {
			mkdir($destinationDirectory, 0775, true);
		}

		file_put_contents($destinationDirectory . DIRECTORY_SEPARATOR . 'report.pdf', 'existing');

		$source = $this->createTemporaryUploadSource('new');
		$upload = UploadedFile::fromLocalFile($source, '../../report.pdf', 'application/pdf');
		$destination = $upload->moveTo($destinationDirectory);

		$this->assertSame($destinationDirectory . DIRECTORY_SEPARATOR . 'report-1.pdf', $destination);
		$this->assertSame('existing', file_get_contents($destinationDirectory . DIRECTORY_SEPARATOR . 'report.pdf'));
		$this->assertSame('new', file_get_contents($destination));

	}

	/** A storage adapter receives the original path and the trimmed object key. */
	public function testStoreFile(): void {

		$source = $this->createTemporaryUploadSource('local contents');
		$upload = UploadedFile::fromLocalFile($source, 'report.txt');
		$storage = $this->createMock(FileStorageInterface::class);
		$storage->expects($this->once())->method('put')->with($source, 'reports/one');

		try {
			$upload->putToStorage(' reports/one ', $storage);
			$this->assertSame('local contents', file_get_contents($source));
		} finally {
			unlink($source);
		}

	}

	/** Reject bad keys and missing sources before touching a provider. */
	public function testStorageValidation(): void {

		$source = $this->createTemporaryUploadSource('test');
		$upload = UploadedFile::fromLocalFile($source, 'file.txt');
		$storage = $this->createMock(FileStorageInterface::class);
		$storage->expects($this->never())->method('put');

		try {
			$upload->putToStorage('  ', $storage);
			$this->fail('A blank key must be rejected.');
		} catch (PairException $error) {
			$this->assertSame(ErrorCodes::INVALID_REQUEST, $error->getCode());
			$this->assertSame('Storage upload requires a non-empty object key', $error->getMessage());
		} finally {
			unlink($source);
		}

		$this->expectException(PairException::class);
		$this->expectExceptionMessage('Temporary upload file is not readable');
		$upload->putToStorage('file.txt', $storage);

	}

	/** Preserve the original S3 named arguments and error, even without the AWS SDK. */
	public function testS3Compatibility(): void {

		$source = $this->createTemporaryUploadSource('test');
		$upload = UploadedFile::fromLocalFile($source, 'file.txt');
		$s3 = $this->createMock(AmazonS3::class);
		$s3->expects($this->once())->method('put')->with($source, 'file.txt');

		try {
			$upload->putToS3(objectKey: ' file.txt ', amazonS3: $s3);
			$this->expectException(PairException::class);
			$this->expectExceptionCode(ErrorCodes::INVALID_REQUEST);
			$this->expectExceptionMessage('S3 upload requires a non-empty object key');
			$upload->putToS3(' ', $s3);
		} finally {
			unlink($source);
		}

	}

	/**
	 * Verify upload error entries remain inspectable and fail when storage is attempted.
	 */
	public function testUploadErrorEntryReportsReadableMessage(): void {

		$upload = UploadedFile::fromArray([
			'name' => 'avatar.png',
			'tmp_name' => '',
			'error' => UPLOAD_ERR_NO_FILE,
			'size' => 0,
			'type' => 'image/png',
		], 'avatar');

		$this->assertFalse($upload->isOk());
		$this->assertSame('No file was submitted for upload', $upload->errorMessage());
		$this->assertSame('image', $upload->mediaCategory());

		$this->expectException(PairException::class);
		$this->expectExceptionMessage('Upload error');

		$upload->moveTo(TEMP_PATH . 'uploaded-file-error-test');

	}

	/**
	 * Verify missing global upload fields fail with an explicit framework exception.
	 */
	public function testFromGlobalsRequiresDeclaredField(): void {

		$this->expectException(PairException::class);
		$this->expectExceptionMessage('Upload field avatar was not found');

		UploadedFile::fromGlobals('avatar');

	}

	/**
	 * Verify dangerous client filenames are reduced to safe storage names.
	 */
	public function testSanitizeFilenameRemovesPathsNullBytesAndUnsafeExtensionCharacters(): void {

		$this->assertSame('file.env', UploadedFile::sanitizeFilename('../.env'));
		$this->assertSame('invoice-final.pdf', UploadedFile::sanitizeFilename("C:\\fakepath\\Invoice Final.PD%F\0"));
		$this->assertSame('file', UploadedFile::sanitizeFilename('***'));

	}

	/**
	 * Create a temporary local file that can stand in for a trusted upload source.
	 */
	private function createTemporaryUploadSource(string $contents): string {

		$source = tempnam(TEMP_PATH, 'upload-source-');

		if (false === $source) {
			$this->fail('Unable to create a temporary upload source.');
		}

		file_put_contents($source, $contents);

		return $source;

	}

	/**
	 * Return bytes for a valid 1x1 PNG image.
	 */
	private function pngBytes(): string {

		$contents = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==', true);

		if (!is_string($contents)) {
			$this->fail('Unable to decode PNG fixture bytes.');
		}

		return $contents;

	}

}
