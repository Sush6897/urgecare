<?php

namespace Tests\Feature;

use App\Models\CallLog;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ExotelPostCallSmsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');

        foreach ([
            '2024_08_07_114802_create_hospotals_table.php',
            '2024_08_10_103432_create_enquiry_table.php',
            '2026_03_07_064529_add_soft_deletes_to_hospitals_table.php',
            '2026_04_15_170706_create_call_logs_table.php',
            '2026_11_28_000000_add_patient_location_to_call_logs.php',
        ] as $file) {
            (require database_path('migrations/'.$file))->up();
        }

        Http::fake([
            'https://api.exotel.com/v1/Accounts/*/Calls/connect.json' => Http::response(['Call' => ['Sid' => 'example-call']]),
            'https://api.exotel.com/v1/Accounts/*/Sms/send.json' => Http::response(),
        ]);
        Http::preventStrayRequests();
    }

    public function test_completed_call_sends_existing_and_new_sms_once(): void
    {
        $id = $this->startCall();

        $this->postCallback($id, 'ringing');
        Http::assertSentCount(1);

        $this->postCallback($id, 'completed');
        $this->postCallback($id, 'completed');

        Http::assertSentCount(4);
        $this->assertSms('1707177364516989149', '917888021021', '8149801662');
        $this->assertSms('1707177738048468288', '919876543210', '7888021021 https://urgecare.in/');
        $this->assertSms('1707168475359519031', '919876543211', 'You just spoke with 9876543210 for ambulance help. For more assistance call https://www.google.com/maps/search/?api=1&query=18.52040%2C73.85670 Team –Urgecare');
        $this->assertSame(CallLog::STATUS_COMPLETED, CallLog::findOrFail($id)->status);
    }

    public function test_unanswered_call_sends_only_the_existing_fallback_sms(): void
    {
        $this->postCallback($this->startCall(), 'no-answer');

        Http::assertSentCount(2);
        $this->assertSms('1707177364516989149', '917888021021', '8149801662');
    }

    public function test_completed_call_uses_separate_coordinates_when_provided(): void
    {
        $id = $this->startCall(['latitude' => 0, 'longitude' => -73.8567]);

        $this->postCallback($id, 'completed');

        $this->assertSms('1707168475359519031', '919876543211', 'https://www.google.com/maps/search/?api=1&query=0.00000000%2C-73.85670000');
    }

    private function startCall(array $overrides = []): int
    {
        return $this->postJson(route('exotel.initiate'), [
            'from' => '9876543210',
            'numbers' => ['9876543211'],
            'patient_name' => 'Test Patient',
            'patient_location' => '18.52040, 73.85670',
        ] + $overrides)->assertCreated()->json('call_log_id');
    }

    private function postCallback(int $id, string $status): void
    {
        $this->postJson(route('exotel.callback'), [
            'CustomField' => (string) $id,
            'CallSid' => 'example-call',
            'Status' => $status,
        ])->assertOk();
    }

    private function assertSms(string $templateId, string $recipient, string $bodyText): void
    {
        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/Sms/send.json')
            && $request['From'] === 'URGKER'
            && $request['DltTemplateId'] === $templateId
            && $request['To'] === $recipient
            && str_contains($request['Body'], $bodyText));
    }
}
