<?php

use PHPUnit\Framework\TestCase;

require_once dirname(__FILE__) . '/../classes/ContractFilingRequest.inc.php';

/**
 * Validation of the body of POST submissions/{submissionId}/contracts.
 * Pure: no OJS classes are loaded.
 */
class ContractFilingRequestTest extends TestCase
{
    private function pdf(): string
    {
        return "%PDF-1.7\n1 0 obj\n<< /Type /Catalog >>\nendobj\n%%EOF\n";
    }

    private function body(array $overrides = []): array
    {
        $pdf = $this->pdf();
        return array_merge([
            'fileName' => 'publishing-agreement-signed.pdf',
            'contentBase64' => base64_encode($pdf),
            'sha256' => hash('sha256', $pdf),
            'signedAt' => '2026-11-17T09:30:00Z',
            'signerName' => 'Ada Lovelace',
            'signerEmail' => 'ada@example.org',
            'provider' => 'docuseal',
            'providerSubmissionId' => 42,
            'logMessage' => 'Publishing agreement signed by Ada Lovelace.',
        ], $overrides);
    }

    private function assertRefused(array $result, int $status, string $error): void
    {
        $this->assertFalse($result['ok']);
        $this->assertSame($status, $result['status']);
        $this->assertSame($error, $result['error']);
        $this->assertNotSame('', $result['errorMessage']);
        $this->assertArrayNotHasKey('value', $result);
    }

    public function testAcceptsAValidBody(): void
    {
        $result = ContractFilingRequest::validate($this->body());

        $this->assertTrue($result['ok']);
        $value = $result['value'];
        $this->assertSame('publishing-agreement-signed.pdf', $value['fileName']);
        $this->assertSame($this->pdf(), $value['content']);
        $this->assertSame(hash('sha256', $this->pdf()), $value['sha256']);
        $this->assertSame('2026-11-17T09:30:00Z', $value['signedAt']);
        $this->assertSame('Ada Lovelace', $value['signerName']);
        $this->assertSame('ada@example.org', $value['signerEmail']);
        $this->assertSame('docuseal', $value['provider']);
        $this->assertSame(42, $value['providerSubmissionId']);
        $this->assertSame('Publishing agreement signed by Ada Lovelace.', $value['logMessage']);
    }

    public function testRefusesABodyThatIsNotAnObject(): void
    {
        $this->assertRefused(ContractFilingRequest::validate(null), 400, 'invalid_body');
        $this->assertRefused(ContractFilingRequest::validate('x'), 400, 'invalid_body');
        $this->assertRefused(ContractFilingRequest::validate([]), 400, 'invalid_body');
    }

    public function testFileNameIsReducedToASafeBasename(): void
    {
        $cases = [
            '../../etc/passwd.pdf' => 'passwd.pdf',
            'C:\\Users\\x\\Agreement.PDF' => 'Agreement.PDF',
            '/var/www/a b.pdf' => 'a b.pdf',
            "we<ird>\"name';.pdf" => 'we_ird__name__.pdf',
            '...hidden.pdf' => 'hidden.pdf',
        ];
        foreach ($cases as $input => $expected) {
            $result = ContractFilingRequest::validate($this->body(['fileName' => $input]));
            $this->assertTrue($result['ok'], $input);
            $this->assertSame($expected, $result['value']['fileName'], $input);
        }
    }

    public function testRefusesAFileNameThatIsNotAPdf(): void
    {
        foreach (['agreement.exe', 'agreement.pdf.php', '.pdf', '', 'dir/', 12, null, str_repeat('a', 200) . '.pdf', "a\0.pdf.php"] as $name) {
            $this->assertRefused(
                ContractFilingRequest::validate($this->body(['fileName' => $name])),
                400,
                'invalid_file_name'
            );
        }
    }

    public function testRefusesContentThatIsNotStrictBase64(): void
    {
        $good = base64_encode($this->pdf());
        foreach (['', 12, null, $good . '!', ' ' . $good, substr($good, 0, -1) . "\n", 'JVBERi0=x'] as $content) {
            $this->assertRefused(
                ContractFilingRequest::validate($this->body(['contentBase64' => $content])),
                400,
                'invalid_content'
            );
        }
    }

    public function testRefusesContentOverTwentyMebibytes(): void
    {
        $this->assertSame(20 * 1024 * 1024, ContractFilingRequest::MAX_BYTES);

        $big = '%PDF-' . str_repeat('A', ContractFilingRequest::MAX_BYTES);
        $result = ContractFilingRequest::validate($this->body([
            'contentBase64' => base64_encode($big),
            'sha256' => hash('sha256', $big),
        ]));

        $this->assertRefused($result, 413, 'file_too_large');
    }

    public function testAcceptsContentOfExactlyTwentyMebibytes(): void
    {
        $exact = '%PDF-' . str_repeat('A', ContractFilingRequest::MAX_BYTES - 5);
        $result = ContractFilingRequest::validate($this->body([
            'contentBase64' => base64_encode($exact),
            'sha256' => hash('sha256', $exact),
        ]));

        $this->assertTrue($result['ok']);
    }

    public function testRefusesContentThatIsNotAPdf(): void
    {
        $html = '<html><script>alert(1)</script></html>';
        $result = ContractFilingRequest::validate($this->body([
            'contentBase64' => base64_encode($html),
            'sha256' => hash('sha256', $html),
        ]));

        $this->assertRefused($result, 400, 'not_a_pdf');
    }

    public function testRefusesAMalformedSha256(): void
    {
        foreach (['', 'abc', str_repeat('g', 64), str_repeat('a', 63), str_repeat('a', 65), 12, null] as $sha) {
            $this->assertRefused(
                ContractFilingRequest::validate($this->body(['sha256' => $sha])),
                400,
                'invalid_sha256'
            );
        }
    }

    public function testRefusesASha256ThatDoesNotMatchTheContent(): void
    {
        $result = ContractFilingRequest::validate($this->body(['sha256' => str_repeat('a', 64)]));

        $this->assertRefused($result, 400, 'sha256_mismatch');
    }

    public function testSha256IsComparedCaseInsensitivelyAndStoredLowerCase(): void
    {
        $upper = strtoupper(hash('sha256', $this->pdf()));
        $result = ContractFilingRequest::validate($this->body(['sha256' => $upper]));

        $this->assertTrue($result['ok']);
        $this->assertSame(strtolower($upper), $result['value']['sha256']);
    }

    public function testAcceptsIsoDates(): void
    {
        foreach (['2026-11-17', '2026-11-17T09:30:00Z', '2026-11-17T09:30:00.123Z', '2026-11-17T09:30:00+01:00'] as $date) {
            $result = ContractFilingRequest::validate($this->body(['signedAt' => $date]));
            $this->assertTrue($result['ok'], $date);
        }
    }

    public function testRefusesADateThatIsNotIso(): void
    {
        foreach (['', 'yesterday', '17.11.2026', '2026-13-01', '2026-02-30', '2026-11-17T25:00:00Z', '2026-11-17 <b>', 12, null] as $date) {
            $this->assertRefused(
                ContractFilingRequest::validate($this->body(['signedAt' => $date])),
                400,
                'invalid_signed_at'
            );
        }
    }

    public function testSignerNameIsCappedAndCleaned(): void
    {
        $result = ContractFilingRequest::validate($this->body(['signerName' => "  <b>Ada</b>\tLovelace\n "]));
        $this->assertTrue($result['ok']);
        $this->assertSame('Ada Lovelace', $result['value']['signerName']);

        foreach (['', '   ', str_repeat('a', 201), 12, null, ['x']] as $name) {
            $this->assertRefused(
                ContractFilingRequest::validate($this->body(['signerName' => $name])),
                400,
                'invalid_signer_name'
            );
        }
    }

    public function testRefusesAnInvalidSignerEmail(): void
    {
        foreach (['', 'ada', 'ada@', "ada@example.org\nBcc: x@example.org", str_repeat('a', 250) . '@example.org', 12, null] as $email) {
            $this->assertRefused(
                ContractFilingRequest::validate($this->body(['signerEmail' => $email])),
                400,
                'invalid_signer_email'
            );
        }
    }

    public function testProviderMustBeDocuseal(): void
    {
        foreach (['', 'DocuSeal', 'adobe', null, 1] as $provider) {
            $this->assertRefused(
                ContractFilingRequest::validate($this->body(['provider' => $provider])),
                400,
                'invalid_provider'
            );
        }
    }

    public function testProviderSubmissionIdMustBeAPositiveInteger(): void
    {
        foreach ([0, -1, 1.5, '42', 'x', null, true] as $id) {
            $this->assertRefused(
                ContractFilingRequest::validate($this->body(['providerSubmissionId' => $id])),
                400,
                'invalid_provider_submission_id'
            );
        }
    }

    public function testLogMessageIsReducedToOnePlainTextLine(): void
    {
        $result = ContractFilingRequest::validate($this->body([
            'logMessage' => "  Signed <script>alert(1)</script> by\r\n<b>Ada</b>\x07 > all \x00 ",
        ]));

        $this->assertTrue($result['ok']);
        $this->assertSame('Signed alert(1) by Ada all', $result['value']['logMessage']);
    }

    public function testRefusesAnEmptyOrOverlongLogMessage(): void
    {
        foreach (['', "\n\t ", '<b></b>', str_repeat('a', 501), 12, null] as $message) {
            $this->assertRefused(
                ContractFilingRequest::validate($this->body(['logMessage' => $message])),
                400,
                'invalid_log_message'
            );
        }

        $result = ContractFilingRequest::validate($this->body(['logMessage' => str_repeat('ä', 500)]));
        $this->assertTrue($result['ok'], '500 characters, counted as characters and not bytes');
    }

    public function testARefusalNeverCarriesTheFileContent(): void
    {
        $secret = '%PDF-SECRET-CONTENT-' . str_repeat('x', 40);
        $result = ContractFilingRequest::validate($this->body([
            'contentBase64' => base64_encode($secret),
            'sha256' => str_repeat('a', 64),
        ]));

        $this->assertFalse($result['ok']);
        $this->assertStringNotContainsString('SECRET', json_encode($result));
        $this->assertStringNotContainsString(base64_encode($secret), json_encode($result));
    }

    public function testServerFileNameCarriesSubmissionAndHash(): void
    {
        $sha = hash('sha256', $this->pdf());
        $name = ContractFilingRequest::serverFileName(17, $sha);

        $this->assertSame('signed-agreement-17-' . $sha . '.pdf', $name);
        $this->assertSame($sha, ContractFilingRequest::sha256FromServerFileName($name, 17));
    }

    public function testServerFileNameOfAnotherSubmissionOrAnotherFileIsNotAMarker(): void
    {
        $sha = hash('sha256', $this->pdf());

        $this->assertNull(ContractFilingRequest::sha256FromServerFileName('signed-agreement-17-' . $sha . '.pdf', 18));
        $this->assertNull(ContractFilingRequest::sha256FromServerFileName('contract-CON.pdf', 17));
        $this->assertNull(ContractFilingRequest::sha256FromServerFileName('signed-agreement-17-' . $sha . '.pdf.php', 17));
        $this->assertNull(ContractFilingRequest::sha256FromServerFileName(null, 17));
    }

    public function testDisplayDateIsTheDayOfSigning(): void
    {
        $this->assertSame('2026-11-17', ContractFilingRequest::displayDate('2026-11-17T09:30:00Z'));
        $this->assertSame('2026-11-17', ContractFilingRequest::displayDate('2026-11-17'));
        $this->assertNull(ContractFilingRequest::displayDate('<script>'));
        $this->assertNull(ContractFilingRequest::displayDate(null));
    }
}
