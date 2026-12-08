<?php

use APP\plugins\generic\xmlEditor\SectionList;
use PHPUnit\Framework\TestCase;

require_once dirname(__FILE__) . '/../SectionList.php';
class SectionListTest extends TestCase
{
    public function testBuildsTheRowWithTypedFields(): void
    {
        $row = SectionList::row('7', ['en' => 'Articles', 'de' => 'Artikel'], ['en' => 'ART'], '0', '2');
        $this->assertSame(7, $row['id']);
        $this->assertSame(['en' => 'Articles', 'de' => 'Artikel'], (array) $row['title']);
        $this->assertSame(['en' => 'ART'], (array) $row['abbrev']);
        $this->assertFalse($row['inactive']);
        $this->assertSame(2.0, $row['seq']);
    }

    public function testInactiveIsABoolean(): void
    {
        $this->assertTrue(SectionList::row(1, [], [], 1, 0)['inactive']);
        $this->assertFalse(SectionList::row(1, [], [], null, 0)['inactive']);
    }

    public function testEmptyLocaleMapsEncodeAsJsonObjects(): void
    {
        // pubReady reads title/abbrev as locale maps; [] would arrive as an array.
        $json = json_encode(SectionList::row(3, null, [], false, 1));
        $this->assertSame('{"id":3,"title":{},"abbrev":{},"inactive":false,"seq":1}', $json);
    }

    public function testDropsNonStringAndEmptyLocaleValues(): void
    {
        $row = SectionList::row(3, ['en' => 'Reviews', 'fr_CA' => '', 'x' => ['nested']], 'plain', false, 1);
        $this->assertSame(['en' => 'Reviews'], (array) $row['title']);
        $this->assertSame([], (array) $row['abbrev']);
    }

    public function testRowsAreOrderedBySeqThenId(): void
    {
        $rows = SectionList::ordered([
            SectionList::row(5, [], [], false, 2),
            SectionList::row(9, [], [], false, 1),
            SectionList::row(4, [], [], false, 2),
        ]);
        $this->assertSame([9, 4, 5], array_column($rows, 'id'));
    }
}
