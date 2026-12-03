<?php

declare(strict_types=1);

namespace App\Services\System\Exports;

use Symfony\Component\HttpFoundation\{BinaryFileResponse};

/** Keep pruning and preparation out of a file while the HTTP response consumes it. */
final class LockedExportDownloadResponse extends BinaryFileResponse {

    public function __construct(string $path, private mixed $fileLock) {

        parent::__construct($path);

    }

    public function sendContent(): static {

        try {
            return parent::sendContent();
        }finally {
            $this->release();
        }

    }

    public function __destruct() {

        $this->release();

    }

    private function release(): void {

        if(is_resource($this->fileLock)) {
            flock($this->fileLock, LOCK_UN);
            fclose($this->fileLock);
        }
        $this->fileLock = null;

    }

}
