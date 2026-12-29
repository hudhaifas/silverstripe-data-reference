<?php

use PHPUnit\Framework\Attributes\DataProvider;
use SilverStripe\Core\Validation\ValidationException;
use SilverStripe\Dev\SapphireTest;

/** Unit test of the rules this module owns for the values of a reference: no database */
class ReferenceValuesTest extends SapphireTest {

    protected $usesDatabase = false;

    public static function kept(): array {
        return [
            'trimmed' => [['Name' => ' Book '], ['Name' => 'Book']],
            'zero is a value' => [['Name' => '0', 'Details' => '0'], ['Name' => '0', 'Details' => '0']],
            'empty clears' => [['Author' => ' ', 'Link' => '', 'Page' => '', 'Date' => null], ['Author' => null, 'Link' => null, 'Page' => null, 'Date' => null]],
            'other fields left out' => [['ID' => 5, 'ObjectsID' => 6], []],
        ];
    }

    #[DataProvider('kept')]
    public function testValuesAreKept(array $given, array $kept) {
        $this->assertSame($kept, ReferenceActions::normalise($given));
    }

    public static function refused(): array {
        return [
            'blank name' => [['Name' => ' '], 'Name'],
            'text as a list' => [['Author' => ['x']], 'Author'],
            'page zero' => [['Page' => 0], 'Page'],
            'page below' => [['Page' => -4], 'Page'],
            'link that runs' => [['Link' => 'javascript:alert(1)'], 'Link'],
            'no such day' => [['Date' => '2023-02-29'], 'Date'],
        ];
    }

    #[DataProvider('refused')]
    public function testValuesAreRefused(array $given, string $field) {
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage("$field must");
        ReferenceActions::normalise($given);
    }
}
