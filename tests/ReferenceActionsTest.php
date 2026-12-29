<?php

use SilverStripe\Core\Validation\ValidationException;
use SilverStripe\Dev\SapphireTest;
use SilverStripe\Dev\TestOnly;
use SilverStripe\ORM\DataObject;
use SilverStripe\Security\Member;

class ReferenceActionsTest extends SapphireTest {

    protected static $extra_dataobjects = [ReferenceActionsTest_Page::class];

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

        foreach (['Link' => 'javascript:1', 'Name' => ' ', 'Date' => '2020-02-30'] as $field => $bad) {
            $this->assertStringContainsString("$field must", $this->refused(fn() => ReferenceActions::update(...[...$of, $one->ID, [$field => $bad]])));
        }
        $this->assertStringContainsString('Nothing', $this->refused(fn() => ReferenceActions::update(...[...$of, $one->ID, []])));
        $this->assertStringContainsString('no reference', $this->refused(fn() => ReferenceActions::remove(...[...$other, $one->ID])));

        // Another member, a visitor, and a class that has no references
        $of[2] = Member::create(['Email' => 'you@example.com']);
        foreach ([$of, [$of[0], $of[1], null], [Member::class, $me->ID, $me]] as $not) {
            $this->assertNotSame('', $this->refused(fn() => ReferenceActions::add(...[...$not, ['Name' => 'x']])));
            $this->assertNotSame('', $this->refused(fn() => ReferenceActions::remove(...[...$not, $one->ID])));
        }
        $this->assertSame(1, Reference::get()->count());

        $of[2] = $me;
        $this->assertSame('Right', ReferenceActions::remove(...[...$of, $one->ID])->Publisher);
        $this->assertSame(0, Reference::get()->count());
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
