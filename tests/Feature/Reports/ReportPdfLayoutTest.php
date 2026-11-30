<?php

namespace Tests\Feature\Reports;

use App\Models\KeyRiskIndicator;
use App\Models\Organization;
use App\Models\Risk;
use App\Models\RiskCategory;
use App\Services\BoardPackAssembler;
use App\Services\ReportDataService;
use App\Support\MeasuredValue;
use App\Support\NairaFigure;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;
use ThirdLine\Platform\Tenancy\TenantContext;
use ThirdLine\Reporting\DocumentRenderer;

/**
 * What the PDFs look like, so far as bytes can say.
 *
 * Shipped: a board pack of 93 pages, one table row to a page, "Page 3 of 0" in
 * the footer, and a contents list whose every link went nowhere — with a green
 * suite, because the tests only checked that a PDF came back.
 */
class ReportPdfLayoutTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    protected function setUp(): void
    {
        parent::setUp();

        $this->org = Organization::create([
            'name' => 'Layout Bank PLC',
            'short_name' => 'LAYB',
            'institution_type' => 'commercial_bank',
            'sector' => 'banking',
            'is_active' => true,
        ]);
        TenantContext::set($this->org->id);

        $category = RiskCategory::create([
            'organization_id' => $this->org->id, 'code' => 'OPS', 'name' => 'Operational Risk',
        ]);

        foreach (range(1, 20) as $n) {
            Risk::create([
                'organization_id' => $this->org->id,
                'risk_code' => sprintf('RK-2026-%04d', $n),
                'title' => "Settlement failure {$n}",
                'description' => 'x',
                'category_id' => $category->id,
                'status' => 'active',
                'inherent_likelihood' => 4,
                'inherent_impact' => 4,
                'inherent_score' => 16,
                'inherent_rating' => 'High',
                'residual_likelihood' => 3,
                'residual_impact' => 3,
                'residual_score' => 9,
                'residual_rating' => 'Medium',
            ]);
        }
    }

    /** @return array<string, array{string, int}> */
    public static function reports(): array
    {
        // Ceilings with room for copy to grow; the defect was 28 and 24.
        return [
            'executive' => ['executive', 5],
            'regulatory' => ['regulatory', 4],
            'risk register' => ['risk_register', 5],
        ];
    }

    #[Test]
    #[DataProvider('reports')]
    public function a_report_is_not_spread_one_row_to_a_page(string $type, int $ceiling): void
    {
        $pdf = $this->render($type);

        $this->assertLessThanOrEqual($ceiling, $this->pageCount($pdf));
    }

    #[Test]
    public function the_board_pack_is_not_spread_one_row_to_a_page(): void
    {
        $this->assertLessThanOrEqual(9, $this->pageCount($this->boardPack()));
    }

    #[Test]
    public function every_page_after_the_cover_is_numbered_against_the_real_total(): void
    {
        $pdf = $this->render('executive');
        $pages = $this->pageCount($pdf);
        $text = $this->content($pdf);

        $this->assertGreaterThan(1, $pages);
        // Booleans, so a failure does not print a megabyte of inflated PDF.
        $this->assertFalse(str_contains($text, $this->encoded('Page 1 of')), 'The cover is numbered.');

        foreach (range(2, $pages) as $page) {
            $this->assertTrue(
                str_contains($text, $this->encoded("Page {$page} of {$pages}")),
                "Page {$page} does not say 'Page {$page} of {$pages}'."
            );
        }
    }

    #[Test]
    public function every_contents_entry_links_to_a_place_in_the_document(): void
    {
        $pdf = $this->boardPack();

        // A link to an anchor that was never registered is written with no
        // destination object, so only resolvable links are counted.
        $this->assertSame(
            count(BoardPackAssembler::DEFAULT_SECTIONS),
            preg_match_all('/\/S\s*\/GoTo\s*\/D\s*\d+ 0 R/', $pdf)
        );
    }

    #[Test]
    public function no_pdf_template_uses_a_float(): void
    {
        foreach (File::allFiles(resource_path('views/reports/pdf')) as $file) {
            $this->assertDoesNotMatchRegularExpression(
                '/float\s*:\s*(left|right)/i',
                $file->getContents(),
                $file->getRelativePathname().': dompdf leaks floats into the body flow; use a table.'
            );
        }
    }

    #[Test]
    public function fixed_tables_declare_columns_that_add_up_to_the_page(): void
    {
        $checked = 0;

        foreach (File::allFiles(resource_path('views/reports/pdf')) as $file) {
            preg_match_all('/<table class="data fixed".*?<\/thead>/s', $file->getContents(), $tables);

            foreach ($tables[0] as $table) {
                if (str_contains($table, '@foreach')) {
                    continue; // the heat map's columns are generated
                }
                preg_match_all('/<th\b/', $table, $cells);
                preg_match_all('/<th style="width: ([\d.]+)%/', $table, $widths);

                $this->assertCount(count($cells[0]), $widths[1], $file->getRelativePathname());
                $this->assertEqualsWithDelta(100, array_sum($widths[1]), 0.01, $file->getRelativePathname());
                $checked++;
            }
        }

        $this->assertGreaterThan(10, $checked);
    }

    #[Test]
    public function a_stored_unit_code_is_not_printed_as_stored(): void
    {
        $this->assertSame('16.50%', MeasuredValue::format(16.5, 'percentage'));
        $this->assertSame('6.50 per 10k accounts', MeasuredValue::format('6.5', 'per_10k_accounts'));
        $this->assertSame('3.00', MeasuredValue::format(3, null));
    }

    #[Test]
    public function an_unmeasured_indicator_prints_no_unit(): void
    {
        KeyRiskIndicator::create([
            'organization_id' => $this->org->id,
            'kri_code' => 'KRI-1',
            'name' => 'Never measured',
            'unit_of_measure' => 'percentage',
            'measurement_frequency' => 'monthly',
        ]);

        $html = view('reports.pdf.sections.kri_dashboard', ['data' => [
            'kris' => KeyRiskIndicator::all(), 'red' => 0, 'amber' => 0, 'green' => 0, 'unmeasured' => 1,
        ]])->render();

        $this->assertStringContainsString('—', $html);
        $this->assertStringNotContainsString('percentage', $html);
    }

    /** @return array<string, array{int|string|null, string, bool}> */
    public static function amounts(): array
    {
        return [
            'nothing' => [null, '₦0.00', false],
            'below a million is exact' => [99_999_999, '₦999,999.99', false],
            'exactly a million' => [100_000_000, '₦1.00m', true],
            'millions' => [4_530_000_000, '₦45.30m', true],
            'billions' => [182_080_000_000, '₦1.82bn', true],
            'rounds up a unit, never 1,000.00m' => [99_999_999_900, '₦1.00bn', true],
            'trillions' => [1_975_308_624_196_800, '₦19.75tn', true],
            'a sum as MySQL returns it' => ['182080000000', '₦1.82bn', true],
            'negative' => [-182_080_000_000, '-₦1.82bn', true],
        ];
    }

    #[Test]
    #[DataProvider('amounts')]
    public function a_headline_amount_is_short_and_says_when_it_was_shortened(int|string|null $kobo, string $expected, bool $short): void
    {
        $this->assertSame($expected, NairaFigure::headline($kobo));
        $this->assertSame($short, NairaFigure::isAbbreviated($kobo));
    }

    private function render(string $type): string
    {
        $asAt = CarbonImmutable::now();
        $payload = app(ReportDataService::class)->payload($type, $this->org, $asAt);
        $payload['organization'] = $this->org;
        $payload['generatedAt'] = $payload['periodAsAt'] = $asAt;

        return app(DocumentRenderer::class)->render($payload['view'], $payload, 'pdf')['content'];
    }

    private function boardPack(): string
    {
        return app(BoardPackAssembler::class)->build($this->org)['content'];
    }

    private function pageCount(string $pdf): int
    {
        return preg_match_all('/\/Type\s*\/Page\b/', $pdf);
    }

    /** Every compressed stream, inflated. */
    private function content(string $pdf): string
    {
        preg_match_all('/stream\r?\n(.*?)\r?\nendstream/s', $pdf, $streams);

        return implode("\n", array_map(fn (string $s): string => (string) @gzuncompress($s), $streams[1]));
    }

    /** dompdf writes text in an embedded font as UTF-16BE. */
    private function encoded(string $text): string
    {
        return mb_convert_encoding($text, 'UTF-16BE', 'UTF-8');
    }
}
