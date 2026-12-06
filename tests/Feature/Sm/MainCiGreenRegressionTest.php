<?php

namespace Tests\Feature\Sm;

use App\Listeners\LogAuthActivity;
use App\Models\ActivityLog;
use App\Models\Incident;
use App\Models\User;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use PHPUnit\Framework\Attributes\Test;
use ThirdLine\Platform\Tenancy\TenantContext;

/** Behaviour the CI-green type cleanup touched, pinned. */
class MainCiGreenRegressionTest extends SmTestCase
{
    #[Test]
    public function notes_earlier_cursor_is_the_oldest_note_of_the_page_shown(): void
    {
        $scenario = $this->makeScenario();
        $ids = [];
        for ($i = 0; $i < 45; $i++) {
            $ids[] = $scenario->notes()->create([
                'organization_id' => $scenario->organization_id, 'kind' => 'assumption',
                'author_id' => $this->actor->id, 'author_name' => $this->actor->name, 'body' => "n{$i}",
            ])->id;
        }
        sort($ids);

        // Newest page = ids[25..44]; oldest shown = ids[25].
        $r = $this->actingAs($this->actor)->get(route('scenario.show', $scenario));
        $r->assertInertia(fn ($p) => $p->where('urls.notesEarlier', fn ($u) => str_contains((string) $u, 'notes_before='.$ids[25])));
        // Second page = ids[5..24]; oldest = ids[5].
        $r = $this->actingAs($this->actor)->get(route('scenario.show', ['scenario' => $scenario, 'notes_before' => $ids[25]]));
        $r->assertInertia(fn ($p) => $p->where('urls.notesEarlier', fn ($u) => str_contains((string) $u, 'notes_before='.$ids[5].'&') || str_ends_with((string) $u, 'notes_before='.$ids[5])));
        // Third page = ids[0..4]: 5 rows, a cursor still exists (total > page) and is ids[0].
        $r = $this->actingAs($this->actor)->get(route('scenario.show', ['scenario' => $scenario, 'notes_before' => $ids[5]]));
        $r->assertInertia(fn ($p) => $p->where('urls.notesEarlier', fn ($u) => str_contains((string) $u, 'notes_before='.$ids[0])));
    }

    #[Test]
    public function auth_listeners_fire_exactly_once_and_log_user_fields(): void
    {
        $before = ActivityLog::withoutGlobalScopes()->where('event', 'login')->count();
        event(new Login('web', $this->actor, false));
        $rows = ActivityLog::withoutGlobalScopes()->where('event', 'login')->get();
        $this->assertCount($before + 1, $rows);
        $row = $rows->last();
        $this->assertSame($this->actor->email, $row->user_email);
        $this->assertSame($this->actor->name, $row->user_name);
        $this->assertSame($this->actor->organization_id, (int) $row->organization_id);
        $this->assertSame(User::class, $row->auditable_type);
    }

    #[Test]
    public function a_non_user_authenticatable_is_logged_with_no_subject_or_profile(): void
    {
        $uid = $this->actor->id;
        $other = new class($uid) implements \Illuminate\Contracts\Auth\Authenticatable
        {
            public function __construct(public int $uid) {}

            public $name = 'X';

            public $email = 'x@y.z';

            public $organization_id = 99;

            public function getAuthIdentifierName()
            {
                return 'id';
            }

            public function getAuthIdentifier()
            {
                return $this->uid;
            }

            public function getAuthPasswordName()
            {
                return 'password';
            }

            public function getAuthPassword()
            {
                return '';
            }

            public function getRememberToken()
            {
                return null;
            }

            public function setRememberToken($v) {}

            public function getRememberTokenName()
            {
                return '';
            }
        };
        (new LogAuthActivity)->handleLogin(new Login('web', $other, false));
        $row = ActivityLog::withoutGlobalScopes()->where('event', 'login')->latest('id')->first();
        $this->assertNull($row->auditable_type);
        $this->assertNull($row->user_email);
    }

    #[Test]
    public function failed_login_with_no_user_and_with_user(): void
    {
        event(new Failed('web', null, ['email' => 'ghost@example.test', 'password' => 'secret']));
        $row = ActivityLog::withoutGlobalScopes()->where('event', 'login_failed')->latest('id')->first();
        $this->assertSame('ghost@example.test', $row->user_email);
        $this->assertNull($row->user_id);
        event(new Failed('web', $this->actor, ['email' => $this->actor->email]));
        $row = ActivityLog::withoutGlobalScopes()->where('event', 'login_failed')->latest('id')->first();
        $this->assertSame($this->actor->organization_id, (int) $row->organization_id);
    }

    #[Test]
    public function next_reference_falls_back_to_the_signed_in_user_when_no_tenant_is_resolved(): void
    {
        Incident::withoutGlobalScopes()->create([
            'organization_id' => $this->actor->organization_id, 'incident_ref' => 'INC-'.now()->year.'-007',
            'title' => 't', 'description' => 'd', 'status' => 'Reported', 'severity' => 'Low',
            'incident_type' => 'Operational', 'reported_at' => now(), 'detected_at' => now(), 'occurred_at' => now(),
        ]);
        TenantContext::clear();
        $this->actingAs($this->actor);
        $this->assertSame('INC-'.now()->year.'-008', Incident::nextReference('INC', true, 'incident_ref'));
    }

    #[Test]
    public function loss_by_basel_event_type_is_tenant_scoped_after_to_base(): void
    {
        $mk = fn (int $org, int $minor) => Incident::withoutGlobalScopes()->create([
            'organization_id' => $org, 'incident_ref' => 'INC-X-'.$org, 'title' => 't', 'description' => 'd',
            'status' => 'Reported', 'severity' => 'Low', 'incident_type' => 'Operational',
            'basel_event_type' => 'Internal Fraud', 'currency' => 'NGN', 'near_miss' => false, 'net_loss_minor' => $minor,
            'reported_at' => now(), 'detected_at' => now(), 'occurred_at' => now(),
        ]);
        $mk($this->actor->organization_id, 500);
        $mk($this->otherOrg->id, 99999);
        TenantContext::set($this->actor->organization_id);

        $rows = app(\App\Services\IncidentService::class)->lossByBaselEventType();
        $this->assertCount(1, $rows);
        $this->assertSame(1, $rows[0]['incidents']);
        $this->assertSame(\App\Support\Money::of(500, 'NGN')->jsonSerialize(), $rows[0]['net_loss']);
    }
}
