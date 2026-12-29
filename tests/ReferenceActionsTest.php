<?php

use SilverStripe\Core\Extension;
use SilverStripe\Core\Validation\ValidationException;
use SilverStripe\Dev\SapphireTest;
use SilverStripe\Dev\TestOnly;
use SilverStripe\ORM\DataObject;
use SilverStripe\ORM\DB;
use SilverStripe\Security\Member;
use SilverStripe\Security\Security;

/** Integration test of the changes on a real database: who may make them, and what is saved */
class ReferenceActionsTest extends SapphireTest {

    protected static $extra_dataobjects = [ReferenceActionsTest_Page::class];

    protected static $required_extensions = [Reference::class => [ReferenceActionsTest_Review::class]];

    private const SOURCE = ['Name' => 'Book', 'Publisher' => 'Wrong', 'Link' => 'https://example.com/a', 'Page' => 3];

    protected function setUp(): void {
        parent::setUp();
        $this->signIn('me@example.com');
    }

    private function signIn(string $email): void {
        // On SQLite the rows of one test are there in the next
        $member = Member::get()->find('Email', $email) ?: Member::create(['Email' => $email]);
        $member->write();
        $this->logInAs($member);
    }

    /** The class and the ID of a new record of the first member's */
    private function page(): array {
        return [ReferenceActionsTest_Page::class, ReferenceActionsTest_Page::create(['EditorEmail' => 'me@example.com'])->write()];
    }

    private function refused(callable $run): string {
        try {
            $run();
        } catch (ValidationException $e) {
            return $e->getMessage();
        }

        return '';
    }

    public function testTheSameReferenceIsAddedOnce() {
        [$class, $id] = $this->page();
        ['Added' => $added, 'Reference' => $one] = ReferenceActions::add($class, $id, self::SOURCE);
        $this->assertTrue($added);
        $this->assertSame(['Added' => false, 'Reference' => $one], ReferenceActions::add($class, $id, self::SOURCE));
        // A zero is not a blank
        $this->assertTrue(ReferenceActions::add($class, $id, self::SOURCE + ['Details' => '0'])['Added']);
        $this->assertEquals([$one, self::SOURCE + ['ID' => $one['ID'] + 1, 'Details' => '0']], ReferenceActions::of($page = $class::get()->byID($id)));
        // A page with no editor is hidden
        $this->assertSame([], ReferenceActions::of($page->update(['EditorEmail' => null])));
    }

    public function testOnlyWhatIsGivenIsChanged() {
        [$class, $id] = $this->page();
        ['Reference' => $one] = ReferenceActions::add($class, $id, self::SOURCE);
        ['Was' => $was, 'Now' => $now] = ReferenceActions::update($class, $id, $one['ID'], ['Publisher' => ' Right ', 'Link' => '', 'Page' => null]);
        $this->assertSame(['Wrong', 'Right'], [$was['Publisher'], $now['Publisher']]);
        $kept = Reference::get()->byID($one['ID']);
        $this->assertSame(['Book', 'Right', null, 0], [$kept->Name, $kept->Publisher, $kept->Link, (int) $kept->Page]);
        // A link from before the rules stops no other correction
        DB::prepared_query('UPDATE "Reference" SET "Link" = ? WHERE "ID" = ?', ['www.example.com', $one['ID']]);
        ReferenceActions::update($class, $id, $one['ID'], ['Author' => 'x']);
        $this->assertStringContainsString('Link must', $this->refused(fn() => ReferenceActions::update($class, $id, $one['ID'], ['Link' => 'example'])));
        $this->assertStringContainsString('a list', $this->refused(fn() => ReferenceActions::add($class, $id, ['Name' => ['x']])));
        $this->assertStringContainsString('Nothing', $this->refused(fn() => ReferenceActions::update($class, $id, $one['ID'], [])));
    }

    public function testAReferenceIsRemovedFromItsOwnRecordAlone() {
        [$class, $id] = $this->page();
        ['Reference' => $one] = ReferenceActions::add($class, $id, self::SOURCE);
        $other = $this->page()[1];
        $this->assertStringContainsString('no reference', $this->refused(fn() => ReferenceActions::remove($class, $other, $one['ID'])));
        $this->assertSame(['Removed' => $one], ReferenceActions::remove($class, $id, $one['ID']));
        $this->assertNull(Reference::get()->byID($one['ID']));
    }

    public function testAFieldThatASiteAddsIsNotOffered() {
        ['Reference' => $one] = ReferenceActions::add(...[...$this->page(), self::SOURCE + ['ReviewStatus' => 'Approved']]);
        $this->assertNull(Reference::get()->byID($one['ID'])->ReviewStatus);
        $this->assertArrayNotHasKey('ReviewStatus', ReferenceActions::fields());
        $fields = ReferenceService::singleton()->Form_AddReference()->Fields();
        $this->assertSame([true, false], [(bool) $fields->dataFieldByName('Name'), (bool) $fields->dataFieldByName('ReviewStatus')]);
    }

    public function testOnlyWhoMayEditTheRecordChangesIt() {
        [$class, $id] = $this->page();
        ['Reference' => $one] = ReferenceActions::add($class, $id, self::SOURCE);
        $changes = [
            fn() => ReferenceActions::add($class, $id, ['Name' => 'x']),
            fn() => ReferenceActions::update($class, $id, $one['ID'], ['Name' => 'x']),
            fn() => ReferenceActions::remove($class, $id, $one['ID']),
        ];
        $this->signIn('you@example.com');
        foreach ($changes as $change) {
            $this->assertStringContainsString('may not edit', $this->refused($change));
        }
        $this->logOut();
        foreach ($changes as $change) {
            $this->assertStringContainsString('may not edit', $this->refused($change));
        }
        $this->assertSame(['Book'], $class::get()->byID($id)->References()->column('Name'));
        // A class that takes no references
        $this->assertSame('No such record.', $this->refused(fn() => ReferenceActions::add(Member::class, 1, ['Name' => 'x'])));
    }
}

class ReferenceActionsTest_Page extends DataObject implements TestOnly {

    private static $table_name = 'ReferenceActionsTest_Page';

    private static $db = ['EditorEmail' => 'Varchar'];

    private static $extensions = [ReferenceExtension_Many::class];

    public function canView($member = null) {
        return (bool) $this->EditorEmail;
    }

    public function canEdit($member = null) {
        $member = $member ?: Security::getCurrentUser();

        return $member && $member->Email === $this->EditorEmail;
    }
}

class ReferenceActionsTest_Review extends Extension implements TestOnly {

    private static $db = ['ReviewStatus' => 'Varchar'];
}
