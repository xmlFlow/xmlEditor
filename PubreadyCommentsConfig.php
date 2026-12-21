<?php

/**
 * @file plugins/generic/xmlEditor/PubreadyCommentsConfig.php
 *
 * @class PubreadyCommentsConfig
 *
 * @brief A validated pubReady comments connection: origin, journal id and the
 * 32 decoded key bytes. Build it only through PubreadyCommentsSettings.
 */

namespace APP\plugins\generic\xmlEditor;

final class PubreadyCommentsConfig
{
    public function __construct(
        public readonly string $baseUrl,
        public readonly string $journalId,
        #[\SensitiveParameter]
        public readonly string $keyBytes,
    ) {
    }

    /** Keeps the key bytes out of var_dump/print_r and error reports. */
    public function __debugInfo(): array
    {
        return ['baseUrl' => $this->baseUrl, 'journalId' => $this->journalId, 'keyBytes' => '[hidden]'];
    }
}
