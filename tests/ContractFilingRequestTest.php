<?php

use APP\plugins\generic\xmlEditor\ContractFilingRequest;
use PHPUnit\Framework\TestCase;

require_once dirname(__FILE__) . '/../ContractFilingRequest.php';

class ContractFilingRequestTest extends TestCase
{
    private const PDF = "%PDF-1.7\n1 0 obj\n<<>>\nendobj\n%%EOF\n";

    private function body(array $overrides = []): array
    {
        return array_merge([
            'fileName' => 'publishing-agreement-123.pdf',
            'contentBase64' => base64_encode(self::PDF),
            'sha256' => hash('sha256', self::PDF),
            'signedAt' => '2026-11-17T10:15:30.000Z',
            'signerName' => 'Ada Lovelace',
            'signerEmail' => 'ada@example.org',
            'provider' => 'docuseal',
            'providerSubmissionId' => 42,
            'logMessage' => 'Publishing agreement signed by Ada Lovelace on 2026-11-17 (DocuSeal submission 42).',
        ], $overrides);
    }

    private function assertRefused(array|string|null $body, string $error, int $status = 400): void
    {
        $result = ContractFilingRequest::parse($body);
        $this->assertFalse($result['ok'], 'the body should be refused');
        $this->assertSame($status, $result['status']);
        $this->assertSame($error, $result['error']);
        $this->assertNotSame('', $result['errorMessage']);
    }

    public function testAcceptsAValidBody(): void
    {
        $result = ContractFilingRequest::parse($this->body());

        $this->assertTrue($result['ok']);
        $request = $result['value'];
        $this->assertInstanceOf(ContractFilingRequest::class, $request);
        $this->assertSame('publishing-agreement-123.pdf', $request->fileName);
        $this->assertSame(self::PDF, $request->content);
        $this->assertSame(hash('sha256', self::PDF), $request->sha256);
        $this->assertSame('Ada Lovelace', $request->signerName);
        $this->assertSame('ada@example.org', $request->signerEmail);
        $this->assertSame(42, $request->providerSubmissionId);
        $this->assertSame('2026-11-17T10:15:30.000Z', $request->signedAt);
    }

    public function testSha256IsComparedCaseInsensitivelyAndStoredLowerCase(): void
    {
        $result = ContractFilingRequest::parse($this->body(['sha256' => strtoupper(hash('sha256', self::PDF))]));

        $this->assertTrue($result['ok']);
        $this->assertSame(hash('sha256', self::PDF), $result['value']->sha256);
    }

    public function testRefusesABodyThatIsNotAnObject(): void
    {
        $this->assertRefused(null, 'invalid_body');
        $this->assertRefused('{"fileName":"a.pdf"}', 'invalid_body');
        $this->assertRefused(['a.pdf', 'b'], 'invalid_body');
    }

    public function testRefusesUnsafeFileNames(): void
    {
        foreach ([
            '../etc/passwd.pdf',
            'dir/contract.pdf',
            'dir\\contract.pdf',
            '.hidden.pdf',
            'contract.pdf.php',
            'contract.exe',
            'contract',
            "con\0tract.pdf",
            "con\ntract.pdf",
            'a..b.pdf',
            str_repeat('a', 200) . '.pdf',
            '',
            12,
        ] as $name) {
            $this->assertRefused($this->body(['fileName' => $name]), 'invalid_file_name');
        }
    }

    public function testAcceptsOrdinaryFileNames(): void
    {
        foreach (['Vertrag Müller (signed).pdf', 'agreement_2026-11-17.PDF'] as $name) {
            $this->assertTrue(ContractFilingRequest::parse($this->body(['fileName' => $name]))['ok'], $name);
        }
    }

    public function testRefusesContentThatIsNotStrictBase64(): void
    {
        $valid = base64_encode(self::PDF);
        foreach ([
            '',
            'data:application/pdf;base64,' . $valid,
            substr($valid, 0, 10) . "\n" . substr($valid, 10),
            $valid . '!',
            rtrim($valid, '=') . '-_',
            'abc',
            ['x'],
        ] as $content) {
            $this->assertRefused($this->body(['contentBase64' => $content]), 'invalid_content');
        }
    }

    public function testRefusesContentThatIsNotAPdf(): void
    {
        $html = '<html><script>alert(1)</script></html>';
        $this->assertRefused(
            $this->body(['contentBase64' => base64_encode($html), 'sha256' => hash('sha256', $html)]),
            'not_a_pdf'
        );
    }

    public function testRefusesContentOverTheSizeCapWith413(): void
    {
        $big = '%PDF-' . str_repeat('A', 64);
        $body = $this->body(['contentBase64' => base64_encode($big), 'sha256' => hash('sha256', $big)]);

        $result = ContractFilingRequest::parse($body, 32);
        $this->assertFalse($result['ok']);
        $this->assertSame(413, $result['status']);
        $this->assertSame('file_too_large', $result['error']);

        $this->assertTrue(ContractFilingRequest::parse($body, 69)['ok'], 'a file of exactly the cap is accepted');
    }

    public function testTheDefaultCapIsTwentyMebibytes(): void
    {
        $this->assertSame(20 * 1024 * 1024, ContractFilingRequest::MAX_BYTES);
    }

    public function testRefusesAMalformedOrWrongSha256(): void
    {
        $this->assertRefused($this->body(['sha256' => 'abc']), 'invalid_sha256');
        $this->assertRefused($this->body(['sha256' => str_repeat('g', 64)]), 'invalid_sha256');
        $this->assertRefused($this->body(['sha256' => 7]), 'invalid_sha256');
        $this->assertRefused($this->body(['sha256' => hash('sha256', 'other bytes')]), 'sha256_mismatch');
    }

    public function testRefusesABadSignedAt(): void
    {
        foreach (['', 'yesterday', '17.11.2026', '2026-13-01T00:00:00Z', '2026-02-30', '2026-11-17 10:15:30', 1763374530] as $value) {
            $this->assertRefused($this->body(['signedAt' => $value]), 'invalid_signed_at');
        }
    }

    public function testAcceptsIsoDatesWithAndWithoutTime(): void
    {
        foreach (['2026-11-17', '2026-11-17T10:15:30Z', '2026-11-17T10:15:30+01:00', '2026-11-17T10:15:30.123456Z'] as $value) {
            $this->assertTrue(ContractFilingRequest::parse($this->body(['signedAt' => $value]))['ok'], $value);
        }
    }

    public function testRefusesBadSignerDetails(): void
    {
        $this->assertRefused($this->body(['signerName' => '']), 'invalid_signer_name');
        $this->assertRefused($this->body(['signerName' => "  \t "]), 'invalid_signer_name');
        $this->assertRefused($this->body(['signerName' => str_repeat('n', 201)]), 'invalid_signer_name');
        $this->assertRefused($this->body(['signerName' => ['Ada']]), 'invalid_signer_name');
        $this->assertRefused($this->body(['signerEmail' => 'not-an-email']), 'invalid_signer_email');
        $this->assertRefused($this->body(['signerEmail' => "ada@example.org\r\nBcc: x@example.org"]), 'invalid_signer_email');
        $this->assertRefused($this->body(['signerEmail' => str_repeat('a', 250) . '@example.org']), 'invalid_signer_email');
    }

    public function testSignerNameLosesTagsAndControlCharacters(): void
    {
        $result = ContractFilingRequest::parse($this->body(['signerName' => " Ada <b>Love</b>\u{0007}lace\n"]));

        $this->assertTrue($result['ok']);
        $this->assertSame('Ada Lovelace', $result['value']->signerName);
    }

    public function testRefusesAnyOtherProvider(): void
    {
        $this->assertRefused($this->body(['provider' => 'docusign']), 'invalid_provider');
        $this->assertRefused($this->body(['provider' => 'DocuSeal']), 'invalid_provider');
        $body = $this->body();
        unset($body['provider']);
        $this->assertRefused($body, 'invalid_provider');
    }

    public function testProviderSubmissionIdMustBeAPositiveInteger(): void
    {
        foreach ([0, -1, 1.5, '42', null, true] as $value) {
            $this->assertRefused($this->body(['providerSubmissionId' => $value]), 'invalid_provider_submission_id');
        }
    }

    public function testLogMessageIsReducedToOnePlainTextLine(): void
    {
        $result = ContractFilingRequest::parse($this->body([
            'logMessage' => "  Signed by <script>alert(1)</script><b>Ada</b>\r\nsecond line\u{0000}\u{001B}[31m \u{202E}end  ",
        ]));

        $this->assertTrue($result['ok']);
        $this->assertSame('Signed by alert(1)Ada second line[31m end', $result['value']->logMessage);
    }

    public function testRefusesAnEmptyOrOverlongLogMessage(): void
    {
        $this->assertRefused($this->body(['logMessage' => '']), 'invalid_log_message');
        $this->assertRefused($this->body(['logMessage' => '<b></b>']), 'invalid_log_message');
        $this->assertRefused($this->body(['logMessage' => str_repeat('x', 501)]), 'invalid_log_message');
        $this->assertRefused($this->body(['logMessage' => 5]), 'invalid_log_message');
        $this->assertTrue(ContractFilingRequest::parse($this->body(['logMessage' => str_repeat('ü', 500)]))['ok']);
    }

    public function testRefusesInvalidUtf8(): void
    {
        $this->assertRefused($this->body(['logMessage' => "Signed \xC3\x28"]), 'invalid_log_message');
        $this->assertRefused($this->body(['signerName' => "Ada \xFF"]), 'invalid_signer_name');
    }
}
