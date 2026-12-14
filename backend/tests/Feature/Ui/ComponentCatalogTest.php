<?php

namespace Tests\Feature\Ui;

use DOMDocument;
use DOMXPath;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class ComponentCatalogTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // The static catalogue must render without any database dependency.
        // Force the array session driver so the web middleware group does not
        // read/write a sessions table even when the surrounding environment
        // (T05 migrations, a database-backed session driver) is in flux.
        config(['session.driver' => 'array']);
    }

    public function test_catalog_route_renders_successfully(): void
    {
        $response = $this->get(route('design-system.index'));

        $response->assertOk();
        $response->assertViewIs('design-system.index');
        $response->assertSee('Katalog komponen Almira HRIS', false);
    }

    public function test_catalog_displays_component_specific_dom_and_states(): void
    {
        $response = $this->get(route('design-system.index'));

        $response->assertOk();

        // Component-specific hooks, not just component names that also appear
        // in the controller's filter list.
        foreach ([
            'class="data-table"',
            'class="filter-bar"',
            'class="wizard-step"',
            'class="timeline-item"',
            'class="attachment-row"',
            'class="job-row"',
            'role="progressbar"',
            'aria-current="step"',
            'aria-haspopup="dialog"',
            'data-dialog-open=',
            'data-submit-guard',
            'data-debounce',
            'data-error-summary',
            'data-field-target="contact_email"',
            'name="leave_request_id"',
            'form="confirm-demo-reject-form"',
            'data-demo-submit',
            'data-sidebar-toggle',
            'aria-sort="ascending"',
            'aria-current="page"',
            'badge badge-success',
            'Menunggu pemindaian',
        ] as $snippet) {
            $response->assertSee($snippet, false);
        }
    }

    public function test_catalog_exposes_accessible_labels_and_states(): void
    {
        $response = $this->get(route('design-system.index'));

        $response->assertOk();

        // Skip link and main landmark.
        $response->assertSee('Lewati ke konten utama', false);
        $response->assertSee('id="main-content"', false);
        $response->assertSee('lang="id"', false);

        // Active navigation and permission-aware filtering.
        $response->assertDontSee('Audit &amp; pekerjaan', false);
        $response->assertDontSee('Audit & pekerjaan', false);

        // Form associations, mapped error targets, and error wiring.
        $response->assertSee('for="full_name"', false);
        $response->assertSee('id="contact_email"', false);
        $response->assertSee('aria-describedby="contact_email-help contact_email-error"', false);
        $response->assertSee('href="#contact_email"', false);
        $response->assertSee('aria-invalid="true"', false);
        $response->assertSee('id="form-errors"', false);
        $response->assertSee('role="alert"', false);

        // Non-color status cues and live regions.
        $response->assertSee('aria-live="polite"', false);

        // Dialog semantics and wizard progress.
        $response->assertSee('role="dialog"', false);
        $response->assertSee('aria-modal="true"', false);
        $response->assertSee('aria-current="step"', false);

        // Table region, sorting and pagination affordances.
        $response->assertSee('role="region"', false);
        $response->assertSee('aria-sort="ascending"', false);
        $response->assertSee('Menampilkan', false);

        // Off-canvas background/inert hooks and no-JS-safe navigation.
        $response->assertSee('data-shell-background', false);
        $response->assertSee('data-sidebar-focus', false);
    }

    public function test_catalog_has_no_duplicate_ids(): void
    {
        $response = $this->get(route('design-system.index'));
        $response->assertOk();

        $xpath = $this->xpath($response->getContent());
        $ids = [];

        foreach ($xpath->query('//*[@id]') as $node) {
            $ids[] = $node->getAttribute('id');
        }

        $duplicates = array_keys(array_filter(array_count_values($ids), fn ($count) => $count > 1));

        $this->assertSame([], $duplicates, 'Duplicate IDs: '.implode(', ', $duplicates));
    }

    public function test_catalog_renders_without_touching_the_database(): void
    {
        $queries = [];

        DB::listen(function ($query) use (&$queries): void {
            $queries[] = $query->sql;
        });

        $this->get(route('design-system.index'))->assertOk();

        $this->assertSame([], $queries, 'The catalogue view must not issue database queries.');
    }

    public function test_design_tokens_are_complete_and_light_only(): void
    {
        $tokens = file_get_contents(resource_path('css/tokens.css'));
        $app = file_get_contents(resource_path('css/app.css'));

        $expectedHex = [
            '--canvas' => '#F3F4F1',
            '--surface' => '#FFFFFF',
            '--surface-subtle' => '#F7F7F5',
            '--border' => '#E8E9E5',
            '--text-primary' => '#1C1C1C',
            '--text-secondary' => '#62645F',
            '--text-muted' => '#71736E',
            '--accent' => '#C94318',
            '--accent-bright' => '#EB5A2B',
            '--accent-soft' => '#FCEDE7',
            '--on-dark' => '#FFFFFF',
            '--success' => '#23744B',
            '--success-soft' => '#E9F5ED',
            '--danger' => '#B8323D',
            '--danger-soft' => '#FCEBED',
            '--warning' => '#946000',
            '--warning-soft' => '#FFF3DD',
            '--neutral' => '#62645F',
            '--neutral-soft' => '#F0F1EE',
        ];

        preg_match_all('/--([a-z0-9-]+):\s*([^;]+);/i', $tokens, $matches, PREG_SET_ORDER);
        $map = [];
        foreach ($matches as $match) {
            $map[$match[1]] = strtoupper(trim($match[2]));
        }

        foreach ($expectedHex as $token => $hex) {
            $this->assertSame(
                strtoupper($hex),
                $map[ltrim($token, '-')] ?? null,
                "Token {$token} must equal {$hex}"
            );
        }

        $expectedScalars = [
            'radius-input' => '12PX',
            'radius-card-inner' => '12PX',
            'radius-card' => '16PX',
            'radius-pill' => '999PX',
            'space-1' => '4PX',
            'space-2' => '8PX',
            'space-3' => '12PX',
            'space-4' => '16PX',
            'space-5' => '20PX',
            'space-6' => '24PX',
            'space-8' => '32PX',
            'space-10' => '40PX',
            'duration-fast' => '120MS',
            'duration-normal' => '180MS',
            'duration-slow' => '240MS',
            'metric-weight' => '400',
        ];

        foreach ($expectedScalars as $token => $value) {
            $this->assertSame($value, $map[$token] ?? null, "Token --{$token} must equal {$value}");
        }

        $this->assertStringContainsString("'Inter'", $tokens);
        $this->assertStringContainsString('color-scheme: light', $tokens);
        $this->assertStringNotContainsString('prefers-color-scheme: dark', $app);

        // No-JS behaviour and focus shape are explicit CSS decisions.
        $this->assertStringContainsString('html:not(.js) .shell-sidebar', $app);
        $this->assertStringContainsString('html.js .shell-sidebar', $app);
        $this->assertStringNotContainsString("outline-offset: 2px;\n        border-radius: 4px;", $app);
    }

    public function test_two_component_instances_do_not_duplicate_ids(): void
    {
        $html = Blade::render(
            '<x-wizard :steps="$steps" :current="1" />'
            .'<x-wizard :steps="$steps" :current="2" />'
            .'<x-approval-timeline :steps="[]" />'
            .'<x-approval-timeline :steps="[]" />'
            .'<x-job-status :jobs="[]" />'
            .'<x-job-status :jobs="[]" />',
            ['steps' => [['label' => 'Satu'], ['label' => 'Dua']]]
        );

        $xpath = $this->xpath($html);
        $ids = [];
        foreach ($xpath->query('//*[@id]') as $node) {
            $ids[] = $node->getAttribute('id');
        }

        $duplicates = array_keys(array_filter(array_count_values($ids), fn ($count) => $count > 1));

        $this->assertSame([], $duplicates, 'Duplicate IDs: '.implode(', ', $duplicates));
    }

    public function test_error_summary_supports_id_map_and_autofocus(): void
    {
        $html = Blade::render(
            '<x-form-error-summary :errors="$errors" :field-id-map="$map" focus-on-mount />',
            [
                'errors' => ['email' => ['Email tidak valid.']],
                'map' => ['email' => 'contact_email'],
            ]
        );

        $this->assertStringContainsString('data-error-summary', $html);
        $this->assertStringContainsString('data-autofocus', $html);
        $this->assertStringContainsString('href="#contact_email"', $html);
        $this->assertStringContainsString('data-field-target="contact_email"', $html);
    }

    public function test_confirm_dialog_carries_hidden_fields_and_mandatory_reason(): void
    {
        Route::post('/__t09/confirm', function (Request $request) {
            return response()->json([
                'leave_request_id' => $request->input('leave_request_id'),
                'decision' => $request->input('decision'),
                'rejection_reason' => $request->input('rejection_reason'),
            ]);
        });

        $html = Blade::render(
            '<x-confirm-dialog id="t09-confirm" title="Tolak" action-label="Tolak" '
            .':action="$action" form-id="t09-confirm-form" :hidden-fields="$hidden" '
            .':reason="true" :reason-required="true" reason-name="rejection_reason" '
            .'reason-label="Alasan penolakan" />',
            [
                'action' => '/__t09/confirm',
                'hidden' => ['leave_request_id' => 'LR-204', 'decision' => 'rejected'],
            ]
        );

        $xpath = $this->xpath($html);
        $form = $xpath->query('//form[@id="t09-confirm-form"]')->item(0);

        $this->assertNotNull($form, 'The confirm dialog must render its form.');
        $this->assertSame('/__t09/confirm', $form->getAttribute('action'));
        $this->assertSame('post', strtolower($form->getAttribute('method')));

        $this->assertNotNull(
            $xpath->query('//form[@id="t09-confirm-form"]/input[@type="hidden"][@name="leave_request_id"][@value="LR-204"]')->item(0),
            'Hidden non-CSRF fields must live inside the form.'
        );

        $reason = $xpath->query('//form[@id="t09-confirm-form"]//textarea[@name="rejection_reason"]')->item(0);
        $this->assertNotNull($reason, 'Reason field must live inside the form.');
        $this->assertTrue($reason->hasAttribute('required'), 'Reject reason must be mandatory when requested.');

        $this->post('/__t09/confirm', [
            'leave_request_id' => 'LR-204',
            'decision' => 'rejected',
            'rejection_reason' => 'Saldo tidak mencukupi.',
        ])->assertOk()->assertJson([
            'leave_request_id' => 'LR-204',
            'decision' => 'rejected',
            'rejection_reason' => 'Saldo tidak mencukupi.',
        ]);
    }

    public function test_dialog_query_parameter_marks_a_dialog_for_auto_open(): void
    {
        $response = $this->get(route('design-system.index', ['dialog' => 'open']));

        $response->assertOk();
        $response->assertSee('data-dialog-auto-open', false);
    }

    public function test_catalog_returns_404_outside_local_and_testing(): void
    {
        $original = $this->app['env'];

        try {
            $this->app['env'] = 'production';
            $this->get(route('design-system.index'))->assertNotFound();
        } finally {
            $this->app['env'] = $original;
        }
    }

    public function test_catalog_does_not_leak_database_or_environment_errors(): void
    {
        $response = $this->get(route('design-system.index'));

        $response->assertOk();
        $response->assertDontSee('SQLSTATE', false);
        $response->assertDontSee('APP_KEY', false);
        $response->assertDontSee('Whoops', false);
        $response->assertDontSee('Exception', false);
    }

    private function xpath(string $html): DOMXPath
    {
        $document = new DOMDocument;
        libxml_use_internal_errors(true);
        $document->loadHTML('<div>'.$html.'</div>');
        libxml_clear_errors();

        return new DOMXPath($document);
    }
}
