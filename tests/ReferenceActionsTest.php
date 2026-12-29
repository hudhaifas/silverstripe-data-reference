<?php

use SilverStripe\Core\Validation\ValidationException;
use SilverStripe\Dev\SapphireTest;
use SilverStripe\Dev\TestOnly;
use SilverStripe\ORM\DataObject;
use SilverStripe\Security\Member;

/** The changes on a real database: who may make them, and what is saved */
class ReferenceActionsTest extends SapphireTest {

    protected static $extra_dataobjects = [ReferenceActionsTest_Page::class, ReferenceActionsTest_Other::class];

    private function refused(callable $run): string {
        try {
            $run();
        } catch (ValidationException $e) {
            return $e->getMessage();
        }

        return '';
    }

    public function testAReferenceIsAddedCorrectedAndRemoved() {
        $me = Member::create(['Email' => 'me@example.com']);
        $me->write();
        $of = [ReferenceActionsTest_Page::class, ReferenceActionsTest_Page::create(['EditorEmail' => 'me@example.com'])->write(), $me];
        $other = [ReferenceActionsTest_Page::class, ReferenceActionsTest_Page::create(['EditorEmail' => 'me@example.com'])->write(), $me];
        $source = ['Name' => ' Book ', 'Publisher' => 'Wrong', 'Link' => 'https://example.com/a', 'Page' => 3, 'Date' => '2020-02-03', 'ID' => 99];

        [$one, $added] = ReferenceActions::add(...[...$of, $source]);
        $this->assertSame(['Book', true], [$one->Name, $added]);
        [$same, $added] = ReferenceActions::add(...[...$of, $source]);
        $this->assertSame([(int) $one->ID, false], [(int) $same->ID, $added]);

        [$was, $now] = ReferenceActions::update(...[...$of, $one->ID, ['Publisher' => 'Right', 'Link' => '', 'Page' => null]]);
        $this->assertSame(['Wrong', 'Right', 'Book'], [$was->Publisher, $now->Publisher, $now->Name]);
        $kept = Reference::get()->byID($one->ID);
        $this->assertSame([null, 0, '2020-02-03'], [$kept->Link, (int) $kept->Page, $kept->Date]);

        // A zero is a value, on the way in and when compared
        [$zero, $added] = ReferenceActions::add(...[...$other, ['Name' => '0', 'Details' => '0']]);
        $this->assertSame(['0', '0', true], [$zero->Name, Reference::get()->byID($zero->ID)->Details, $added]);
        $this->assertTrue(ReferenceActions::add(...[...$other, ['Name' => '0']])[1]);
        $this->assertFalse(ReferenceActions::add(...[...$other, ['Name' => '0', 'Details' => '0', 'Author' => ' ']])[1]);
        $this->assertSame('0', ReferenceActions::update(...[...$other, $zero->ID, ['Author' => '0']])[1]->Author);

        // What the model itself refuses, and what this class does
        foreach ([['Name' => str_repeat('x', 256)], ['Link' => 'javascript:1']] as $bad) {
            $this->assertNotSame('', $this->refused(fn() => ReferenceActions::update(...[...$of, $one->ID, $bad])));
        }
        $this->assertStringContainsString('Nothing', $this->refused(fn() => ReferenceActions::update(...[...$of, $one->ID, []])));
        $this->assertStringContainsString('no reference', $this->refused(fn() => ReferenceActions::remove(...[...$other, $one->ID])));

        // Another member, a visitor, a class that has no references, and one whose References are something else
        $otherID = ReferenceActionsTest_Other::create()->write();
        $of[2] = Member::create(['Email' => 'you@example.com']);
        foreach ([$of, [$of[0], $of[1], null], [Member::class, $me->ID, $me], [ReferenceActionsTest_Other::class, $otherID, $me]] as $not) {
            $this->assertNotSame('', $this->refused(fn() => ReferenceActions::add(...[...$not, ['Name' => 'x']])));
            $this->assertNotSame('', $this->refused(fn() => ReferenceActions::remove(...[...$not, $one->ID])));
        }
        $this->assertSame(3, Reference::get()->count());

        $of[2] = $me;
        $this->assertSame('Right', ReferenceActions::remove(...[...$of, $one->ID])->Publisher);
        $this->assertNull(Reference::get()->byID($one->ID));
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
        return $member && $member->Email === $this->EditorEmail;
    }
}

/** Has a relation of the same name to another model */
class ReferenceActionsTest_Other extends DataObject implements TestOnly {

    private static $table_name = 'ReferenceActionsTest_Other';

    private static $has_one = ['Parent' => ReferenceActionsTest_Other::class];

    private static $has_many = ['References' => ReferenceActionsTest_Other::class . '.Parent'];

    public function canView($member = null) {
        return true;
    }

    public function canEdit($member = null) {
        return true;
    }
}
