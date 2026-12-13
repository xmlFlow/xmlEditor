<?php

use APP\plugins\generic\xmlEditor\FileApi;
use PHPUnit\Framework\TestCase;

require_once dirname(__FILE__) . '/../FileApi.php';
class FileApiTest extends TestCase
{
    public function testDefaultStagesAreAllFive(): void
    {
        $this->assertSame([1, 2, 3, 4, 5], FileApi::parseStages(null));
        $this->assertSame([1, 2, 3, 4, 5], FileApi::parseStages(''));
    }

    public function testStagesAreFilteredDeduplicatedAndSorted(): void
    {
        $this->assertSame([3, 5], FileApi::parseStages('5,3,3,9,x,-1'));
        $this->assertSame([], FileApi::parseStages('7,8'));
    }

    public function testFileStagesPerWorkflowStage(): void
    {
        $this->assertSame([2], FileApi::fileStagesFor([1]));
        $this->assertSame([19, 20], FileApi::fileStagesFor([2]));
        $this->assertSame([4, 5, 15], FileApi::fileStagesFor([3]));
        $this->assertSame([6, 9, 11, 10], FileApi::fileStagesFor([4, 5]));
    }

    public function testDependentQueryAndNoteFilesAreNeverListed(): void
    {
        $all = FileApi::fileStagesFor([1, 2, 3, 4, 5]);
        foreach ([3, 17, 18] as $hidden) {
            $this->assertNotContains($hidden, $all);
            $this->assertNull(FileApi::stageIdFor($hidden));
        }
    }

    public function testStageIdForFileStage(): void
    {
        $this->assertSame(1, FileApi::stageIdFor(2));
        $this->assertSame(2, FileApi::stageIdFor(20));
        $this->assertSame(3, FileApi::stageIdFor(5));
        $this->assertSame(4, FileApi::stageIdFor(9));
        $this->assertSame(5, FileApi::stageIdFor(10));
    }

    public function testUploadStages(): void
    {
        foreach ([2, 6, 9, 10, 11] as $ok) {
            $this->assertTrue(FileApi::canUploadTo($ok), (string) $ok);
        }
        foreach ([3, 4, 5, 13, 15, 17, 18, 19, 20, 21] as $no) {
            $this->assertFalse(FileApi::canUploadTo($no), (string) $no);
        }
    }

    public function testRevisionsAreRefusedOnReviewStages(): void
    {
        foreach ([3, 13, 17, 18, 21] as $other) {
            $this->assertFalse(FileApi::canReviseIn($other));
        }
        foreach ([4, 5, 15, 19, 20] as $review) {
            $this->assertFalse(FileApi::canReviseIn($review));
        }
        foreach ([2, 6, 9, 10, 11] as $ok) {
            $this->assertTrue(FileApi::canReviseIn($ok));
        }
    }

    public function testDecodesBase64AndDataUris(): void
    {
        $error = null;
        $this->assertSame('hello', FileApi::decodeData(base64_encode('hello'), $error));
        $this->assertSame('hello', FileApi::decodeData('data:text/plain;base64,' . base64_encode('hello'), $error));
        $this->assertNull($error);
    }

    public function testRejectsInvalidOrEmptyData(): void
    {
        foreach ([null, '', '***', 42, ['x']] as $bad) {
            $error = null;
            $this->assertNull(FileApi::decodeData($bad, $error));
            $this->assertSame('invalid_data', $error);
        }
    }

    public function testRejectsDataOverTheLimit(): void
    {
        $error = null;
        $this->assertNull(FileApi::decodeData(base64_encode(str_repeat('a', 11)), $error, 10));
        $this->assertSame('file_too_large', $error);
        $error = null;
        $this->assertSame(str_repeat('a', 10), FileApi::decodeData(base64_encode(str_repeat('a', 10)), $error, 10));
    }

    public function testLimitIsFiftyMebibytesOfDecodedBytes(): void
    {
        $this->assertSame(50 * 1024 * 1024, FileApi::MAX_BYTES);
    }

    public function testRejectsHugeEncodedPayloadWithoutDecoding(): void
    {
        $error = null;
        $this->assertNull(FileApi::decodeData(str_repeat('A', 100), $error, 10));
        $this->assertSame('file_too_large', $error);
    }

    public function testCleanNameStripsPathsAndControlCharacters(): void
    {
        $this->assertSame('evil.docx', FileApi::cleanName('../../etc/evil.docx'));
        $this->assertSame('a b.pdf', FileApi::cleanName("a\x00 b.pdf"));
        $this->assertSame('x.xml', FileApi::cleanName('C:\\temp\\x.xml'));
        $this->assertNull(FileApi::cleanName('   '));
        $this->assertNull(FileApi::cleanName(['a']));
        $this->assertSame(255, mb_strlen(FileApi::cleanName(str_repeat('ä', 300))));
    }

    public function testExtension(): void
    {
        $this->assertSame('docx', FileApi::extension('Paper.DOCX'));
        $this->assertSame('bin', FileApi::extension('noext'));
        $this->assertSame('bin', FileApi::extension('x.p h p'));
    }

    public function testMimetypeComesFromTheBytes(): void
    {
        // A client name of .docx does not make PDF bytes a Word file.
        $this->assertSame('application/pdf', FileApi::detectMimetype("%PDF-1.4\n%\xe2\xe3\xcf\xd3\n", 'docx', []));
        $this->assertSame('image/png', FileApi::detectMimetype(base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg=='), 'txt', []));
    }

    public function testCoreAmbiguousMapRefinesOnlyTheDetectedContainer(): void
    {
        $map = ['docx:application/zip' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'];
        $zip = "PK\x05\x06" . str_repeat("\x00", 18);
        $this->assertSame('application/vnd.openxmlformats-officedocument.wordprocessingml.document', FileApi::refineMimetype('application/zip', 'docx', $map));
        $this->assertSame('application/pdf', FileApi::refineMimetype('application/pdf', 'docx', $map));
        $this->assertSame('application/octet-stream', FileApi::refineMimetype(null, 'docx', $map));
        $this->assertSame('application/octet-stream', FileApi::refineMimetype('', 'docx', $map));
        $this->assertNotSame('', FileApi::detectMimetype($zip, 'docx', $map));
    }

    public function testContentDispositionIsSafe(): void
    {
        $header = FileApi::contentDisposition("Übersicht \"final\";.pdf");
        $this->assertStringStartsWith('attachment; filename="', $header);
        $this->assertStringNotContainsString('"final"', $header);
        $this->assertStringContainsString("filename*=UTF-8''%C3%9Cbersicht", $header);
        $this->assertSame(1, preg_match('/^[\x20-\x7e]+$/', $header));
    }

    public function testUploaderRole(): void
    {
        $this->assertNull(FileApi::uploaderRole(null, 2, [], false, []));
        $this->assertSame('reviewer', FileApi::uploaderRole(7, 5, [FileApi::ROLE_AUTHOR], true, [FileApi::ROLE_MANAGER]));
        $this->assertSame('editor', FileApi::uploaderRole(7, 9, [FileApi::ROLE_ASSISTANT, FileApi::ROLE_AUTHOR], false, []));
        $this->assertSame('author', FileApi::uploaderRole(7, 2, [FileApi::ROLE_AUTHOR], false, [FileApi::ROLE_MANAGER]));
        $this->assertSame('reviewer', FileApi::uploaderRole(7, 4, [], true, []));
        // A reviewer's review file says reviewer even when the reviewer holds other roles.
        $this->assertSame('reviewer', FileApi::uploaderRole(7, 4, [FileApi::ROLE_SUB_EDITOR], true, []));
        $this->assertSame('reviewer', FileApi::uploaderRole(7, 19, [FileApi::ROLE_AUTHOR], true, []));
        $this->assertSame('editor', FileApi::uploaderRole(7, 9, [FileApi::ROLE_SUB_EDITOR], true, []));
        $this->assertSame('editor', FileApi::uploaderRole(7, 11, [], false, [FileApi::ROLE_SITE_ADMIN]));
        $this->assertSame('other', FileApi::uploaderRole(7, 11, [], false, []));
    }

    public function testEditorialRoles(): void
    {
        $this->assertTrue(FileApi::hasEditorialRole([FileApi::ROLE_AUTHOR, FileApi::ROLE_SUB_EDITOR]));
        $this->assertFalse(FileApi::hasEditorialRole([FileApi::ROLE_AUTHOR, FileApi::ROLE_REVIEWER]));
    }

    public function testIsoDate(): void
    {
        $this->assertNull(FileApi::isoDate(null));
        $this->assertNull(FileApi::isoDate('not a date'));
        $this->assertMatchesRegularExpression('/^2026-01-02T03:04:05[+-]\d\d:\d\d$/', FileApi::isoDate('2026-01-02 03:04:05'));
    }

    public function testListItemShape(): void
    {
        $row = FileApi::listItem('12', 'paper.docx', '9', '3', 'Article Text', null, 'application/x', '2026-01-02 03:04:05', '2', 'editor');
        $this->assertSame(
            ['id', 'name', 'fileStage', 'stageId', 'genreId', 'genreName', 'reviewRoundId', 'chapterId', 'mimetype', 'updatedAt', 'revisions', 'uploaderRole'],
            array_keys($row)
        );
        $this->assertSame(12, $row['id']);
        $this->assertSame(9, $row['fileStage']);
        $this->assertSame(4, $row['stageId']);
        $this->assertSame(3, $row['genreId']);
        $this->assertNull($row['reviewRoundId']);
        $this->assertNull($row['chapterId']);
        $this->assertSame(2, $row['revisions']);
        $this->assertSame('editor', $row['uploaderRole']);
    }

    public function testListItemNeverCarriesUploaderIdentity(): void
    {
        $row = FileApi::listItem(1, 'a', 5, null, null, 8, 'x', null, 1, 'reviewer');
        $json = json_encode($row);
        $this->assertStringNotContainsString('uploaderUserId', $json);
        $this->assertStringNotContainsString('email', $json);
        $this->assertNull($row['genreId']);
        $this->assertSame(8, $row['reviewRoundId']);
    }

    public function testGenreRow(): void
    {
        // category stays core's integer (1 document, 2 artwork, 3 supplementary).
        $this->assertSame(['id' => 3, 'name' => 'Article Text', 'category' => 1], FileApi::genreRow('3', 'Article Text', '1'));
    }
}
