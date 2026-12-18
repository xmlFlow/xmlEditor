<?php

namespace APP\plugins\generic\xmlEditor\tests;

use APP\plugins\generic\xmlEditor\ContractFilingRequest;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once dirname(__FILE__) . '/../ContractFilingRequest.php';

/**
 * Body validation of POST submissions/{submissionId}/contracts.
 * No OJS dependency: the validator is a plain class.
 */
class ContractFilingRequestTest extends TestCase
{
    private const PDF = "%PDF-1.7\n1 0 obj\n<<>>\nendobj\n%%EOF\n";

    private function body(array $overrides = []): array
    {
        return array_merge([
            'fileName' => 'publishing-agreement-42.pdf',
            'contentBase64' => base64_encode(self::PDF),
            'sha256' => hash('sha256', self::PDF),
            'signedAt' => '2026-11-17T09:30:00Z',
            'signerName' => 'Ada Lovelace',
            'signerEmail' => 'ada@example.org',
            'provider' => 'docuseal',
            'providerSubmissionId' => 1234,
            'logMessage' => 'Publishing agreement signed by Ada Lovelace (simple electronic signature).',
        ], $overrides);
    }

    private function assertRefused(array $result, int $status, string $error): void
    {
        $this->assertFalse($result['ok'], 'expected a refusal');
        $this->assertSame($status, $result['status']);
        $this->assertSame($error, $result['error']);
        $this->assertNotSame('', $result['errorMessage']);
    }

    public function testValidBodyIsAccepted(): void
    {
        $result = ContractFilingRequest::validate($this->body());

        $this->assertTrue($result['ok']);
        $value = $result['value'];
        $this->assertSame('publishing-agreement-42.pdf', $value['fileName']);
        $this->assertSame(self::PDF, $value['content']);
        $this->assertSame(hash('sha256', self::PDF), $value['sha256']);
        $this->assertSame('2026-11-17T09:30:00Z', $value['signedAt']);
        $this->assertSame('2026-11-17', $value['signedDate']);
        $this->assertSame('Ada Lovelace', $value['signerName']);
        $this->assertSame('ada@example.org', $value['signerEmail']);
        $this->assertSame(1234, $value['providerSubmissionId']);
    }

    public function testNonArrayBodyIsRefused(): void
    {
        $this->assertRefused(ContractFilingRequest::validate(null), 400, 'invalid_body');
        $this->assertRefused(ContractFilingRequest::validate('x'), 400, 'invalid_body');
    }

    public function testUpperCaseShaIsNormalised(): void
    {
        $result = ContractFilingRequest::validate($this->body(['sha256' => strtoupper(hash('sha256', self::PDF))]));
        $this->assertTrue($result['ok']);
        $this->assertSame(hash('sha256', self::PDF), $result['value']['sha256']);
    }

    public function testFileNameIsReducedToItsBasename(): void
    {
        $result = ContractFilingRequest::validate($this->body(['fileName' => '../../etc/agree ment.PDF']));
        $this->assertTrue($result['ok']);
        $this->assertSame('agree_ment.PDF', $result['value']['fileName']);

        $result = ContractFilingRequest::validate($this->body(['fileName' => 'C:\\Users\\x\\contract.pdf']));
        $this->assertSame('contract.pdf', $result['value']['fileName']);
    }

    /**
     * @dataProvider badFileNames
     */
    #[DataProvider('badFileNames')]
    public function testBadFileNameIsRefused($fileName): void
    {
        $this->assertRefused(ContractFilingRequest::validate($this->body(['fileName' => $fileName])), 400, 'invalid_file_name');
    }

    public static function badFileNames(): array
    {
        return [
            'missing' => [null],
            'not a string' => [12],
            'empty' => [''],
            'no pdf extension' => ['contract.php'],
            'double extension' => ['contract.pdf.php'],
            'only extension' => ['.pdf'],
            'null byte' => ["contract.pdf\0.php"],
            'too long' => [str_repeat('a', 300) . '.pdf'],
        ];
    }

    /**
     * @dataProvider badBase64
     */
    #[DataProvider('badBase64')]
    public function testBadBase64IsRefused($content): void
    {
        $this->assertRefused(ContractFilingRequest::validate($this->body(['contentBase64' => $content])), 400, 'invalid_content');
    }

    public static function badBase64(): array
    {
        return [
            'missing' => [null],
            'not a string' => [[1]],
            'empty' => [''],
            'illegal characters' => ['JVBERi0x*Jc='],
            'whitespace' => ["JVBE\nRi0x"],
            'bad padding' => ['JVBERi0'],
            'data uri' => ['data:application/pdf;base64,' . base64_encode(self::PDF)],
        ];
    }

    public function testContentThatIsNotAPdfIsRefused(): void
    {
        $html = '<html><script>alert(1)</script></html>';
        $result = ContractFilingRequest::validate($this->body([
            'contentBase64' => base64_encode($html),
            'sha256' => hash('sha256', $html),
        ]));
        $this->assertRefused($result, 400, 'not_a_pdf');
    }

    public function testOversizedContentIs413(): void
    {
        $big = '%PDF-' . str_repeat('a', ContractFilingRequest::MAX_PDF_BYTES);
        $result = ContractFilingRequest::validate($this->body([
            'contentBase64' => base64_encode($big),
            'sha256' => hash('sha256', $big),
        ]));
        $this->assertRefused($result, 413, 'file_too_large');
    }

    public function testContentAtTheLimitIsAccepted(): void
    {
        $max = '%PDF-' . str_repeat('a', ContractFilingRequest::MAX_PDF_BYTES - 5);
        $result = ContractFilingRequest::validate($this->body([
            'contentBase64' => base64_encode($max),
            'sha256' => hash('sha256', $max),
        ]));
        $this->assertTrue($result['ok']);
    }

    /**
     * @dataProvider badHashes
     */
    #[DataProvider('badHashes')]
    public function testMalformedShaIsRefused($sha): void
    {
        $this->assertRefused(ContractFilingRequest::validate($this->body(['sha256' => $sha])), 400, 'invalid_sha256');
    }

    public static function badHashes(): array
    {
        return [
            'missing' => [null],
            'not a string' => [5],
            'too short' => [str_repeat('a', 63)],
            'too long' => [str_repeat('a', 65)],
            'not hex' => [str_repeat('g', 64)],
            'trailing newline' => [str_repeat('a', 64) . "\n"],
        ];
    }

    public function testShaThatDoesNotMatchTheBytesIsRefused(): void
    {
        $result = ContractFilingRequest::validate($this->body(['sha256' => hash('sha256', 'other bytes')]));
        $this->assertRefused($result, 400, 'sha256_mismatch');
    }

    /**
     * @dataProvider goodDates
     */
    #[DataProvider('goodDates')]
    public function testIsoDatesAreAccepted(string $signedAt, string $day): void
    {
        $result = ContractFilingRequest::validate($this->body(['signedAt' => $signedAt]));
        $this->assertTrue($result['ok']);
        $this->assertSame($day, $result['value']['signedDate']);
    }

    public static function goodDates(): array
    {
        return [
            'date only' => ['2026-11-17', '2026-11-17'],
            'utc' => ['2026-11-17T09:30:00Z', '2026-11-17'],
            'milliseconds' => ['2026-11-17T09:30:00.123Z', '2026-11-17'],
            'offset' => ['2026-11-17T23:30:00+02:00', '2026-11-17'],
        ];
    }

    /**
     * @dataProvider badDates
     */
    #[DataProvider('badDates')]
    public function testBadDatesAreRefused($signedAt): void
    {
        $this->assertRefused(ContractFilingRequest::validate($this->body(['signedAt' => $signedAt])), 400, 'invalid_signed_at');
    }

    public static function badDates(): array
    {
        return [
            'missing' => [null],
            'number' => [1731835800],
            'empty' => [''],
            'prose' => ['yesterday'],
            'not a calendar day' => ['2026-02-30'],
            'month 13' => ['2026-13-01T00:00:00Z'],
            'hour 25' => ['2026-11-17T25:00:00Z'],
            'markup' => ['2026-11-17<script>'],
        ];
    }

    public function testSignerNameIsCleaned(): void
    {
        $result = ContractFilingRequest::validate($this->body(['signerName' => "  <b>Ada</b>\tLovelace\n"]));
        $this->assertTrue($result['ok']);
        $this->assertSame('Ada Lovelace', $result['value']['signerName']);
    }

    public function testBadSignerNameIsRefused(): void
    {
        foreach ([null, 7, '', '   ', '<b></b>', str_repeat('a', 256)] as $name) {
            $this->assertRefused(ContractFilingRequest::validate($this->body(['signerName' => $name])), 400, 'invalid_signer_name');
        }
    }

    public function testBadSignerEmailIsRefused(): void
    {
        $bad = [null, 7, '', 'ada', 'ada@', "ada@example.org\nBcc: x@y.z", 'Ada <ada@example.org>', str_repeat('a', 250) . '@example.org'];
        foreach ($bad as $email) {
            $this->assertRefused(ContractFilingRequest::validate($this->body(['signerEmail' => $email])), 400, 'invalid_signer_email');
        }
    }

    public function testOnlyDocusealIsAProvider(): void
    {
        foreach ([null, '', 'DocuSeal', 'other', 1] as $provider) {
            $this->assertRefused(ContractFilingRequest::validate($this->body(['provider' => $provider])), 400, 'invalid_provider');
        }
    }

    public function testProviderSubmissionIdMustBeAPositiveInteger(): void
    {
        foreach ([null, 0, -1, 1.5, '12', 'abc', true] as $id) {
            $this->assertRefused(ContractFilingRequest::validate($this->body(['providerSubmissionId' => $id])), 400, 'invalid_provider_submission_id');
        }
    }

    public function testLogMessageIsReducedToPlainText(): void
    {
        $result = ContractFilingRequest::validate($this->body([
            'logMessage' => "Signed by <script>alert(1)</script><b>Ada</b>\r\n\x07 on\t2026-11-17",
        ]));
        $this->assertTrue($result['ok']);
        $this->assertSame('Signed by alert(1)Ada on 2026-11-17', $result['value']['logMessage']);
    }

    public function testBadLogMessageIsRefused(): void
    {
        foreach ([null, 3, '', " \n ", '<p></p>', str_repeat('x', 501)] as $message) {
            $this->assertRefused(ContractFilingRequest::validate($this->body(['logMessage' => $message])), 400, 'invalid_log_message');
        }
    }

    public function testLogMessageOfExactly500CharactersIsAccepted(): void
    {
        $message = str_repeat("\u{00E4}", 500);
        $result = ContractFilingRequest::validate($this->body(['logMessage' => $message]));
        $this->assertTrue($result['ok']);
        $this->assertSame($message, $result['value']['logMessage']);
    }

    public function testServerFileNameCarriesNoClientText(): void
    {
        $sha = hash('sha256', self::PDF);
        // The submission id keeps two submissions with the same PDF apart on disk.
        $this->assertSame('contract-42-' . $sha . '.pdf', ContractFilingRequest::serverFileName(42, $sha));
    }
}
