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
            'page of a form' => [['Page' => '12'], ['Page' => 12]],
            'link in Arabic' => [['Link' => 'https://example.com/كتاب?x=1'], ['Link' => 'https://example.com/كتاب?x=1']],
            'day' => [['Date' => '2024-02-29'], ['Date' => '2024-02-29']],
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
            'page in words' => [['Page' => 'four'], 'Page'],
            'page with a part' => [['Page' => 1.5], 'Page'],
            'page as a list' => [['Page' => [4]], 'Page'],
            'link that runs' => [['Link' => 'javascript:alert(1)'], 'Link'],
            'link without http' => [['Link' => 'example.com/a'], 'Link'],
            'link with a space' => [['Link' => 'https://example.com/a b'], 'Link'],
            'link as a list' => [['Link' => ['https://example.com']], 'Link'],
            'no such day' => [['Date' => '2023-02-29'], 'Date'],
            'day the other way' => [['Date' => '29-02-2024'], 'Date'],
        ];
    }

    #[DataProvider('refused')]
    public function testValuesAreRefused(array $given, string $field) {
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage("$field must");
        ReferenceActions::normalise($given);
    }
}
