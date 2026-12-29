<?php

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
        [$one, $added] = ReferenceActions::add($class, $id, self::SOURCE);
        $this->assertTrue($added);
        [$same, $added] = ReferenceActions::add($class, $id, self::SOURCE);
        $this->assertSame([(int) $one->ID, false], [(int) $same->ID, $added]);
        // A zero is not a blank
        $this->assertTrue(ReferenceActions::add($class, $id, self::SOURCE + ['Details' => '0'])[1]);
        $this->assertSame(['0', null], $class::get()->byID($id)->References()->sort('ID', 'DESC')->column('Details'));
    }

    public function testOnlyWhatIsGivenIsChanged() {
        [$class, $id] = $this->page();
        [$one] = ReferenceActions::add($class, $id, self::SOURCE);
        [$was, $now] = ReferenceActions::update($class, $id, $one->ID, ['Publisher' => 'Right', 'Link' => '', 'Page' => null]);
        $this->assertSame(['Wrong', 'Right'], [$was->Publisher, $now->Publisher]);
        $kept = Reference::get()->byID($one->ID);
        $this->assertSame(['Book', 'Right', null, 0], [$kept->Name, $kept->Publisher, $kept->Link, (int) $kept->Page]);
        $this->assertStringContainsString('Nothing', $this->refused(fn() => ReferenceActions::update($class, $id, $one->ID, [])));
    }

    public function testAReferenceIsRemovedFromItsOwnRecordAlone() {
        [$class, $id] = $this->page();
        [$one] = ReferenceActions::add($class, $id, self::SOURCE);
        $other = $this->page()[1];
        $this->assertStringContainsString('no reference', $this->refused(fn() => ReferenceActions::remove($class, $other, $one->ID)));
        $this->assertSame('Book', ReferenceActions::remove($class, $id, $one->ID)->Name);
        $this->assertNull(Reference::get()->byID($one->ID));
    }

    public function testOnlyWhoMayEditTheRecordChangesIt() {
        [$class, $id] = $this->page();
        [$one] = ReferenceActions::add($class, $id, self::SOURCE);
        $changes = [
            fn() => ReferenceActions::add($class, $id, ['Name' => 'x']),
            fn() => ReferenceActions::update($class, $id, $one->ID, ['Name' => 'x']),
            fn() => ReferenceActions::remove($class, $id, $one->ID),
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

    public function testTheModelHasTheSameRulesWithoutTheActions() {
        [$class, $id] = $this->page();
        $record = $class::get()->byID($id);
        [$one] = ReferenceActions::add($class, $id, self::SOURCE);
        $this->assertStringContainsString('Link must', $this->refused(fn() => $record->References()->add(Reference::create(['Name' => 'x', 'Link' => 'ftp:x']))));

        // An old reference with a link that is refused now: its other fields can be corrected
        DB::prepared_query('UPDATE "Reference" SET "Link" = ? WHERE "ID" = ?', ['www.example.com', $one->ID]);
        $this->assertSame('Right', ReferenceActions::update($class, $id, $one->ID, ['Publisher' => 'Right'])[1]->Publisher);
        $this->assertStringContainsString('Link must', $this->refused(fn() => ReferenceActions::update($class, $id, $one->ID, ['Link' => 'example'])));

        $may = function () use ($one, $record) {
            $one = Reference::get()->byID($one->ID);

            return [$one->canCreate(null, ['Parent' => $record]), $one->canEdit(), $one->canDelete()];
        };
        $this->assertSame([true, true, true], $may());
        $this->signIn('you@example.com');
        $this->assertSame([false, false, false], array_map('boolval', $may()));
        // One of no record is the administrator's
        $this->assertFalse((bool) Reference::create(['Name' => 'x'])->canEdit());
    }
}

class ReferenceActionsTest_Page extends DataObject implements TestOnly {

    private static $table_name = 'ReferenceActionsTest_Page';

    private static $db = ['EditorEmail' => 'Varchar'];

    private static $extensions = [ReferenceExtension_Many::class];

    public function canView($member = null) {
        return true;
    }

    public function canEdit($member = null) {
        $member = $member ?: Security::getCurrentUser();

        return $member && $member->Email === $this->EditorEmail;
    }
}
