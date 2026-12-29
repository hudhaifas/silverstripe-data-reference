<?php

use PHPUnit\Framework\Attributes\DataProvider;
use SilverStripe\Dev\SapphireTest;

/** Unit test of the rules of Reference for its values, whoever saves it: no database */
class ReferenceValuesTest extends SapphireTest {

    protected $usesDatabase = false;

    public static function refused(): array {
        return [
            'blank name' => [['Name' => ' '], 'Name'],
            'page zero' => [['Page' => 0], 'Page'],
            'page below' => [['Page' => -4], 'Page'],
            'link that runs' => [['Link' => 'javascript:alert(1)'], 'Link'],
            'no such day' => [['Date' => '2023-02-29'], 'Date'],
        ];
    }

    #[DataProvider('refused')]
    public function testValuesAreRefused(array $given, string $field) {
        $messages = Reference::create($given + ['Name' => 'Book'])->validate()->getMessages();
        $this->assertSame([$field], array_column($messages, 'fieldName'));
    }
}
