<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Seatplus\Auth\Models\Permissions\Permission;
use Seatplus\Web\Models\Onboarding;

require_once __DIR__.'/helpers.php';

/*
 * Impersonation browser tests, run against the assembled core app.
 *
 * Starting and stopping impersonation are POST routes, so the UI must submit them as POST
 * (Inertia <Link method="post"> / router.post), and a plain top-level GET navigation to their URLs
 * must not switch the session. These walk both entry points end to end:
 *   - superuser → User List → Impersonate → banner → Stop → back on the User List
 *   - recruiter → application review → Impersonate → banner → Stop → back on the application
 * and then prove that navigating to the URLs directly does nothing.
 */

uses(RefreshDatabase::class);

it('a superuser impersonates a user from the user list and stops again', function (string $device) {
    $character = actingAsCharacter();
    userOfCharacter($character->character_id)->givePermissionTo(Permission::findOrCreate('superuser'));
    makeOnboardedUser('Jane Target');
    cache()->flush();

    $page = deviceVisit($device, route('server.settings', absolute: false));
    // No assertNoSmoke on the settings page: its HorizonStats widget can error under Queue::fake
    // (see SettingsNavigationTest). Unrelated to impersonation.
    $page->waitForText('Jane Target');

    $page->click('li:has-text("Jane Target") button:has-text("Impersonate")');

    $page->assertPathIs('/home*');
    $page->assertScript(impersonatingBannerShows('Jane Target'));
    snap($page, "impersonation-superuser-active-{$device}");

    $page->click('button:has-text("Stop")');

    // Stopping returns to the page impersonation was started from.
    $page->waitForText('Available Settings');
    $page->assertPathIs(route('server.settings', absolute: false));
    $page->assertScript(noImpersonatingBanner());
})->with(['desktop', 'iphone']);

it('a recruiter impersonates an applicant from the application review and stops again', function (string $device) {
    $character = actingAsCharacter();
    makeRecruiterOfCorporation($character, 'can accept or deny applications');

    openPostingWithStages($character->corporation_id, [['label' => 'Open', 'role' => null]]);
    $application = seedApplicantAtStage($character->corporation_id, 'Jane Applicant', stage: 0);
    Onboarding::create(['user_id' => $application->applicationable_id]);
    cache()->flush();

    $page = deviceVisit($device, "/recruitment/application/{$application->id}");
    $page->assertNoSmoke();
    $page->waitForText('Jane Applicant');

    $page->click('button:has-text("Impersonate")');

    $page->assertPathIs('/home*');
    $page->assertScript(impersonatingBannerShows('Jane Applicant'));
    snap($page, "impersonation-recruiter-active-{$device}");

    $page->click('button:has-text("Stop")');

    $page->waitForText('Jane Applicant');
    $page->assertPathIs("/recruitment/application/{$application->id}");
    $page->assertScript(noImpersonatingBanner());
})->with(['desktop', 'iphone']);

it('navigating to the start urls does not impersonate', function () {
    $character = actingAsCharacter();
    $superuser = userOfCharacter($character->character_id);
    $superuser->givePermissionTo(Permission::findOrCreate('superuser'));
    makeRecruiterOfCorporation($character, 'can accept or deny applications');

    $target = makeOnboardedUser('Jane Target');
    openPostingWithStages($character->corporation_id, [['label' => 'Open', 'role' => null]]);
    $application = seedApplicantAtStage($character->corporation_id, 'Jane Applicant', stage: 0);
    Onboarding::create(['user_id' => $application->applicationable_id]);
    cache()->flush();

    visit(route('impersonate.start', $target->getKey(), absolute: false));
    visit(route('impersonate.recruit', ['application_id' => $application->id], absolute: false));

    $page = visit('/home');
    $page->waitForText('Characters');
    $page->assertScript(noImpersonatingBanner());

    test()->assertAuthenticatedAs($superuser);
});

it('navigating to the stop url does not end impersonation', function () {
    $character = actingAsCharacter();
    userOfCharacter($character->character_id)->givePermissionTo(Permission::findOrCreate('superuser'));
    $target = makeOnboardedUser('Jane Target');
    cache()->flush();

    $page = visit(route('server.settings', absolute: false));
    $page->waitForText('Jane Target');
    $page->click('li:has-text("Jane Target") button:has-text("Impersonate")');
    $page->assertScript(impersonatingBannerShows('Jane Target'));

    visit(route('impersonate.stop', absolute: false));

    $page = visit('/home');
    $page->waitForText('Characters');
    $page->assertScript(impersonatingBannerShows('Jane Target'));

    test()->assertAuthenticatedAs($target);
});
