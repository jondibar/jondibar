<?php

declare(strict_types=1);

namespace OCA\VideoReels\Http;

use OCP\AppFramework\Http;
use OCP\AppFramework\Http\ICallbackResponse;
use OCP\AppFramework\Http\IOutput;
use OCP\AppFramework\Http\Response;

/**
 * Streams a file with HTTP range support (needed for seeking and by iOS Safari).
 */
class RangeStreamResponse extends Response implements ICallbackResponse {
	private int $start = 0;
	private int $length;

	/**
	 * @param resource $stream
	 */
	public function __construct(
		private $stream,
		private int $size,
		string $mimeType,
		?string $rangeHeader,
		string $etag,
	) {
		parent::__construct();
		$this->length = $size;

		$this->addHeader('Content-Type', $mimeType);
		$this->addHeader('Accept-Ranges', 'bytes');
		// URL contains the etag, so the content never changes
		$this->cacheFor(31536000, false, true);
		$this->setETag($etag);

		if ($rangeHeader !== null && $rangeHeader !== ''
			&& preg_match('/^bytes=(\d*)-(\d*)$/', trim($rangeHeader), $m)) {
			if ($m[1] === '' && $m[2] !== '') {
				// suffix range: last N bytes
				$start = max(0, $size - (int)$m[2]);
				$end = $size - 1;
			} else {
				$start = (int)$m[1];
				$end = $m[2] === '' ? $size - 1 : min((int)$m[2], $size - 1);
			}
			if ($start > $end || $start >= $size) {
				$this->setStatus(Http::STATUS_REQUEST_RANGE_NOT_SATISFIABLE);
				$this->addHeader('Content-Range', 'bytes */' . $size);
				$this->length = 0;
				return;
			}
			$this->start = $start;
			$this->length = $end - $start + 1;
			$this->setStatus(Http::STATUS_PARTIAL_CONTENT);
			$this->addHeader('Content-Range', "bytes $start-$end/$size");
		}
		$this->addHeader('Content-Length', (string)$this->length);
	}

	public function callback(IOutput $output): void {
		if ($this->length === 0) {
			return;
		}
		if ($this->start > 0 && fseek($this->stream, $this->start) !== 0) {
			// not seekable (e.g. object storage): skip forward
			$skip = $this->start;
			while ($skip > 0 && !feof($this->stream)) {
				$skip -= strlen((string)fread($this->stream, min(1 << 20, $skip)));
			}
		}
		$remaining = $this->length;
		while ($remaining > 0 && !feof($this->stream) && !connection_aborted()) {
			$chunk = fread($this->stream, min(1 << 16, $remaining));
			if ($chunk === false || $chunk === '') {
				break;
			}
			$remaining -= strlen($chunk);
			$output->setOutput($chunk);
			flush();
		}
		fclose($this->stream);
	}
}
