<?php

declare(strict_types=1);

use App\Enums\Reports\ReportKey;
use App\Enums\Staff\DefaultRoleEnum;
use App\Enums\Staff\PermissionEnum;
use App\Models\Property\Property;
use App\Models\Reports\ReportLayout;
use App\Services\Reports\ReportRegistry;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Spatie\SimpleExcel\SimpleExcelReader;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Tests\Support\PropertyTestHelper;
use Tests\Support\ReportsTestHelper;

beforeEach(function (): void {
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-06-10 12:00', 'Asia/Kuala_Lumpur'));
});

function reportUrl(Property $property, string $report = 'arrivals', array $query = []): string
{
    return route('reports.show', ['property' => $property->code, 'report' => $report]).'?'.http_build_query([
        'from' => '2026-06-10',
        'to' => '2026-06-10',
        ...$query,
    ]);
}

test('the registry resolves every supported key and rejects an unregistered report', function (): void {
    $registry = app(ReportRegistry::class);

    expect($registry->has(ReportKey::Arrivals))->toBeTrue()
        ->and($registry->definition(ReportKey::Arrivals)->key()->value)->toBe('arrivals')
        ->and($registry->has(ReportKey::Payments))->toBeTrue()
        ->and((new ReportRegistry([]))->has(ReportKey::Occupancy))->toBeFalse();

    foreach (ReportKey::cases() as $key) {
        expect($registry->definition($key)->key())->toBe($key);
    }
});

test('a report page renders the rows, layout and totals of its dates', function (): void {
    $property = ReportsTestHelper::propertyWithArrivals(2)['property'];
    $user = PropertyTestHelper::addStaff($property);

    $response = $this->actingAs($user)->get(reportUrl($property));

    $response->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('reports/show')
            ->where('report', 'arrivals')
            ->where('pagination.total', 2)
            ->where('rows.0.cells.guest', 'Aisha Rahman')
            ->where('totals.total', '0.00')
            ->where('totals.paid', '0.00'));
});

test('the daily report offers permitted reports and its charges link respects the shorter range', function (): void {
    $property = ReportsTestHelper::propertyWithArrivals()['property'];
    $url = route('reports.daily-report', ['property' => $property->code, 'from' => '2026-04-01', 'to' => '2026-06-10']);
    $finance = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Finance);
    $response = $this->actingAs($finance)->get($url)->assertOk();
    expect($response->inertiaProps('reportMenu'))->toBe($response->inertiaProps('reports'));
    $keys = collect($response->inertiaProps('reports'))->flatMap(fn ($group) => array_keys($group));
    expect($keys)->toContain('revenue', 'arrivals')->not->toContain('police-report', 'non-national-guests');
    $this->get($response->inertiaProps('tabs.2.href'))->assertOk()->assertInertia(fn ($page) => $page
        ->where('report', 'daily-charges')->where('filters.from', '2026-05-11')->where('filters.to', '2026-06-10'));
    $this->actingAs(PropertyTestHelper::addStaff($property))->get($url)->assertInertia(fn ($page) => $page->has('reports.Legal.police-report'));
    $this->get(reportUrl($property, 'house-status'))->assertInertia(fn ($page) => $page->where('fixedOrder', true));
});

test('an unknown report slug is not routed', function (): void {
    $property = ReportsTestHelper::propertyWithArrivals()['property'];
    $user = PropertyTestHelper::addStaff($property);

    $this->actingAs($user)
        ->get(route('reports.show', ['property' => $property->code, 'report' => 'nope']))
        ->assertNotFound();
});

test('a user without reports.view cannot open a report', function (): void {
    $property = ReportsTestHelper::propertyWithArrivals()['property'];
    $user = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Housekeeping);

    expect($user->can(PermissionEnum::ReportsView->value))->toBeFalse();

    $this->actingAs($user)->get(route('property.dashboard', ['property' => $property->code]))
        ->assertInertia(fn ($page) => $page->where('reportMenu', []));
    $this->get(reportUrl($property))->assertForbidden();
});

test('another property staff member cannot read a report of this property', function (): void {
    $property = ReportsTestHelper::propertyWithArrivals()['property'];
    $other = ReportsTestHelper::propertyWithArrivals()['property'];
    $outsider = PropertyTestHelper::addStaff($other);

    $this->actingAs($outsider)->get(reportUrl($property))->assertNotFound();
});

test('a report lists only its own property units', function (): void {
    $first = ReportsTestHelper::propertyWithArrivals(1)['property'];
    $second = ReportsTestHelper::propertyWithArrivals(3)['property'];
    $user = PropertyTestHelper::addStaff($first);

    $response = $this->actingAs($user)->get(reportUrl($first));

    $response->assertOk()->assertInertia(fn ($page) => $page->where('pagination.total', 1));
});

test('invalid dates and an excessive date range are refused with a field error', function (): void {
    $property = ReportsTestHelper::propertyWithArrivals()['property'];
    $user = PropertyTestHelper::addStaff($property);

    $this->actingAs($user)->getJson(reportUrl($property, 'arrivals', ['from' => '2026-02-30']))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('from');

    $this->actingAs($user)->getJson(reportUrl($property, 'arrivals', ['from' => '2026-06-01', 'to' => '2026-07-02']))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('to');

    $this->actingAs($user)->getJson(reportUrl($property, 'arrivals', ['from' => '2026-06-10', 'to' => '2026-06-01']))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('to');
});

test('a saved layout keeps its order and visibility and resets to the default', function (): void {
    $property = ReportsTestHelper::propertyWithArrivals()['property'];
    $user = PropertyTestHelper::addStaff($property);
    $columns = array_map(
        static fn ($column): array => ['key' => $column->key, 'visible' => $column->key !== 'phone', 'align' => 'right'],
        app(ReportRegistry::class)->definition(ReportKey::Arrivals)->columns($property),
    );
    $columns[0]['visible'] = true;

    $this->actingAs($user)->putJson(route('reports.layout.update', ['property' => $property->code, 'report' => 'arrivals']), [
        'from' => '2026-06-10',
        'to' => '2026-06-10',
        'orientation' => 'landscape',
        'columns' => $columns,
    ])->assertRedirect();

    $layout = ReportLayout::query()->where('property_id', $property->id)->firstOrFail();
    expect($layout->orientation->value)->toBe('landscape')
        ->and($layout->columns()->where('column_key', 'phone')->value('is_visible'))->toBeFalse();

    $this->actingAs($user)->get(reportUrl($property))
        ->assertInertia(fn ($page) => $page
            ->where('layout.orientation', 'landscape')
            ->where('columns.0.key', 'reservation')
            ->where('columns.0.align', 'right'));

    $this->actingAs($user)->delete(route('reports.layout.destroy', ['property' => $property->code, 'report' => 'arrivals']), [
        'from' => '2026-06-10',
        'to' => '2026-06-10',
    ])->assertRedirect();

    expect(ReportLayout::query()->where('property_id', $property->id)->exists())->toBeFalse();
});

test('a layout with an unknown column or the same column twice is refused', function (): void {
    $property = ReportsTestHelper::propertyWithArrivals()['property'];
    $user = PropertyTestHelper::addStaff($property);
    $definition = app(ReportRegistry::class)->definition(ReportKey::Arrivals);
    $valid = array_map(static fn ($column): array => ['key' => $column->key, 'visible' => true], $definition->columns($property));
    $unknown = [...array_slice($valid, 0, -1), ['key' => 'not-a-column', 'visible' => true]];

    $this->actingAs($user)->putJson(route('reports.layout.update', ['property' => $property->code, 'report' => 'arrivals']), [
        'orientation' => 'portrait',
        'columns' => $unknown,
        'from' => '2026-06-10',
        'to' => '2026-06-10',
    ])->assertUnprocessable()->assertJsonValidationErrors('columns');

    $this->actingAs($user)->putJson(route('reports.layout.update', ['property' => $property->code, 'report' => 'arrivals']), [
        'orientation' => 'portrait',
        'columns' => [$valid[0], $valid[0], ...array_slice($valid, 2)],
        'from' => '2026-06-10',
        'to' => '2026-06-10',
    ])->assertUnprocessable()->assertJsonValidationErrors('columns');
});

test('a layout with every column hidden is refused', function (): void {
    $property = ReportsTestHelper::propertyWithArrivals()['property'];
    $user = PropertyTestHelper::addStaff($property);
    $columns = array_map(
        static fn ($column): array => ['key' => $column->key, 'visible' => false],
        app(ReportRegistry::class)->definition(ReportKey::Arrivals)->columns($property),
    );

    $this->actingAs($user)->putJson(route('reports.layout.update', ['property' => $property->code, 'report' => 'arrivals']), [
        'orientation' => 'portrait',
        'columns' => $columns,
        'from' => '2026-06-10',
        'to' => '2026-06-10',
    ])->assertUnprocessable()->assertJsonValidationErrors('columns');
});

test('a report exports as a PDF with the property name, the dates and the rows', function (): void {
    $property = ReportsTestHelper::propertyWithArrivals()['property'];
    $user = PropertyTestHelper::addStaff($property);

    $response = $this->actingAs($user)->post(route('reports.pdf', ['property' => $property->code, 'report' => 'arrivals']), [
        'from' => '2026-06-10',
        'to' => '2026-06-10',
    ]);

    $response->assertOk();
    expect($response->headers->get('content-type'))->toContain('application/pdf')
        ->and((string) $response->getContent())->toStartWith('%PDF');
});

test('a CSV export protects formula text and keeps amounts numeric', function (): void {
    $context = ReportsTestHelper::propertyWithArrivals(1);
    $property = $context['property'];
    $user = PropertyTestHelper::addStaff($property);
    $context['units'][0]->guests()->firstOrFail()->guest->update(['full_name' => '=HYPERLINK("http://evil.test")']);

    $response = $this->actingAs($user)->post(route('reports.spreadsheet', ['property' => $property->code, 'report' => 'arrivals']), [
        'from' => '2026-06-10',
        'to' => '2026-06-10',
        'format' => 'csv',
    ]);

    $response->assertOk();
    $csv = $response->streamedContent();

    expect($csv)->toContain('\'=HYPERLINK(""http://evil.test"")')
        ->and($csv)->toMatch('/,2,[^\n]*\n/');
});

test('an XLSX export protects formula text in a typed string cell', function (): void {
    $context = ReportsTestHelper::propertyWithArrivals(1);
    $property = $context['property'];
    $user = PropertyTestHelper::addStaff($property);
    $context['units'][0]->guests()->firstOrFail()->guest->update(['full_name' => '@SUM(1+1)']);

    $response = $this->actingAs($user)->post(route('reports.spreadsheet', ['property' => $property->code, 'report' => 'arrivals']), [
        'from' => '2026-06-10',
        'to' => '2026-06-10',
        'format' => 'xlsx',
    ]);

    $response->assertOk();
    $file = $response->baseResponse;

    expect($file)->toBeInstanceOf(BinaryFileResponse::class);

    /** @var BinaryFileResponse $file */
    $path = $file->getFile()->getPathname();
    $rows = SimpleExcelReader::create($path)->getRows()->all();
    $values = array_values($rows[1]);

    expect($values)->toContain('\'@SUM(1+1)')
        ->and($path)->toBeFile();

    $file->deleteFileAfterSend(true);
    ob_start();
    try {
        $file->sendContent();
    } finally {
        ob_end_clean();
    }
    expect($path)->not->toBeFile();
});

test('exporting writes an activity entry without row values', function (): void {
    $property = ReportsTestHelper::propertyWithArrivals()['property'];
    $user = PropertyTestHelper::addStaff($property);

    $this->actingAs($user)->post(route('reports.pdf', ['property' => $property->code, 'report' => 'arrivals']), [
        'from' => '2026-06-10',
        'to' => '2026-06-10',
    ])->assertOk();

    $entry = DB::table('activity_log')->where('event', 'report.exported')->latest('id')->first();

    expect($entry)->not->toBeNull()
        ->and($entry->property_id)->toBe($property->id)
        ->and(json_decode((string) $entry->properties, true))->toMatchArray([
            'report_key' => 'arrivals',
            'from' => '2026-06-10',
            'to' => '2026-06-10',
            'format' => 'pdf',
        ]);
});

test('a report of many rows runs a fixed number of queries', function (): void {
    $property = ReportsTestHelper::propertyWithArrivals(30)['property'];
    $user = PropertyTestHelper::addStaff($property);

    // A returning user: the one-off write that remembers a newly opened property is not part of the page.
    $user->forceFill(['last_property_id' => $property->id])->save();

    DB::flushQueryLog();
    DB::enableQueryLog();
    $this->actingAs($user)->get(reportUrl($property))->assertOk();
    $queries = count(DB::getQueryLog());
    DB::disableQueryLog();

    expect($queries)->toBeLessThan(40);
});
