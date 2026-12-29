<?php

use PHPUnit\Framework\Attributes\DataProvider;
use SilverStripe\Core\Validation\ValidationException;
use SilverStripe\Dev\SapphireTest;

/** Unit test of the rules of Reference for its values, whoever sets them: no database */
class ReferenceValuesTest extends SapphireTest {

    protected $usesDatabase = false;

    public static function kept(): array {
        return [
            'trimmed' => [['Name' => ' Book '], ['Name' => 'Book']],
            'zero is a value' => [['Name' => '0', 'Details' => '0'], ['Name' => '0', 'Details' => '0']],
            'empty clears' => [['Author' => ' ', 'Link' => '', 'Page' => '', 'Date' => null], ['Author' => null, 'Link' => null, 'Page' => null, 'Date' => null]],
        ];
    }

    #[DataProvider('kept')]
    public function testValuesAreKept(array $given, array $kept) {
        $reference = Reference::create()->update($given + ['Name' => 'Book']);
        $this->assertTrue($reference->validate()->isValid());
        $this->assertSame($kept, array_combine(array_keys($kept), array_map([$reference, 'getField'], array_keys($kept))));
    }

    public static function refused(): array {
        return [
            'no name' => [['Author' => 'x', 'Name' => null], 'Name'],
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
        try {
            $messages = array_column(Reference::create()->update($given + ['Name' => 'Book'])->validate()->getMessages(), 'message');
        } catch (ValidationException $e) {
            $messages = [$e->getMessage()];
        }
        $this->assertStringContainsString("$field must", $messages[0] ?? 'nothing refused');
    }
}
