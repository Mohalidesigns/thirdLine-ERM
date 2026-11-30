{{--
    Master layout for every PDF this application produces.

    Structure: cover page → contents → body, with a running header and a footer
    carrying "Page X of Y" on every page after the cover.

    "Page X of Y" is stamped by DocumentRenderer::stampPageNumbers() once the
    document has been paginated, into the gap the footer leaves at its right.
    dompdf has no `counter(pages)`: it printed "Page 3 of 0" on every document.

    NO FLOATS, ANYWHERE. dompdf leaks a float out of its container — including
    out of a position:fixed header or footer — into the body's flow. The header
    and footer used to be floats: every body line was pushed right of the
    header's, and any row tall enough to meet the footer's was shunted to the
    next page, so a 15-row table became 15 pages. Use a table to put two things
    on one line. ReportPdfLayoutTest fails if a float comes back.

    A contents list of up to $inlineContents entries sits at the top of the
    first body page; a longer one gets a page to itself.

    Fonts: DejaVu Sans throughout. It is the only bundled dompdf font that
    carries ₦ (U+20A6); the default Helvetica renders it as a hollow box, which
    on a Nigerian bank's board pack is not a cosmetic problem.
--}}
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $title ?? 'Report' }}</title>
    <style>
        @page {
            margin: 26mm 16mm 22mm 16mm;
        }

        /* The cover is full bleed and supplies its own padding. With no page
           margin, the running header and footer (positioned in that margin)
           fall outside the sheet, so they start on page 2. */
        @page :first {
            margin: 0;
        }

        body {
            font-family: 'DejaVu Sans', sans-serif;
            font-size: 9.5pt;
            line-height: 1.45;
            color: #1f2933;
            margin: 0;
        }

        /* ---------- Running header and footer ---------- */

        #page-header {
            position: fixed;
            top: -19mm;
            left: 0;
            right: 0;
            height: 11mm;
            border-bottom: 0.6pt solid #d9dee5;
        }

        #page-footer {
            position: fixed;
            bottom: -14mm;
            left: 0;
            right: 0;
            height: 8mm;
            border-top: 0.6pt solid #d9dee5;
        }

        table.running { width: 100%; border-collapse: collapse; table-layout: fixed; }
        table.running td { padding: 1.5mm 0 0 0; font-size: 7.5pt; color: #5b6773; vertical-align: top; white-space: nowrap; overflow: hidden; }
        table.running td.right { text-align: right; }
        /* Two lines' room: a right-aligned cell that may not wrap is cut at its
           START, and the start is the code that identifies the document. */
        #page-header table.running td { height: 8mm; padding: 1mm 0; line-height: 1.25; vertical-align: bottom; white-space: normal; }

        /* ---------- Cover ---------- */

        .cover { page-break-after: always; }

        .cover-inner { padding: 22mm 22mm 0 22mm; }

        .cover-rule {
            height: 9mm;
            background: {{ $branding['primary_colour'] }};
            border-bottom: 1.5mm solid {{ $branding['accent_colour'] }};
        }

        .cover-logo { max-height: 22mm; margin-bottom: 10mm; }

        .cover-org {
            font-size: 15pt;
            font-weight: bold;
            color: {{ $branding['primary_colour'] }};
            margin-bottom: 1mm;
        }

        .cover-org-meta { font-size: 8.5pt; color: #5b6773; margin-bottom: 34mm; }

        .cover-title {
            font-size: 30pt;
            font-weight: bold;
            color: {{ $branding['primary_colour'] }};
            line-height: 1.15;
            margin-bottom: 4mm;
        }

        .cover-subtitle { font-size: 12pt; color: #5b6773; margin-bottom: 20mm; }

        .cover-stamp {
            border-top: 0.6pt solid #d9dee5;
            padding-top: 5mm;
            font-size: 8.5pt;
            color: #5b6773;
        }

        .cover-stamp table { width: 100%; border-collapse: collapse; }
        .cover-stamp td { padding: 1.2mm 0; vertical-align: top; }
        .cover-stamp td.label { width: 42mm; color: #8b95a1; }

        .cover-confidential {
            margin-top: 18mm;
            padding: 3mm 4mm;
            background: #f4f6f8;
            border-left: 1mm solid {{ $branding['accent_colour'] }};
            font-size: 8pt;
            color: #5b6773;
        }

        @if (($orientation ?? 'portrait') === 'landscape')
            /* A landscape sheet is 87mm shorter; the portrait spacing pushed
               the confidentiality notice onto a second page. */
            .cover-inner { padding-top: 12mm; }
            .cover-logo { max-height: 16mm; margin-bottom: 5mm; }
            .cover-org-meta { margin-bottom: 14mm; }
            .cover-title { font-size: 26pt; }
            .cover-subtitle { margin-bottom: 10mm; }
            .cover-stamp { padding-top: 3mm; }
            .cover-confidential { margin-top: 8mm; }
        @endif

        /* ---------- Contents ---------- */

        .contents { margin-bottom: 8mm; }
        .contents-page { page-break-after: always; }

        .contents ol { margin: 0; padding-left: 6mm; }
        .contents li { padding: 1.6mm 0; border-bottom: 0.4pt dotted #d9dee5; }
        .contents a { color: {{ $branding['primary_colour'] }}; text-decoration: none; }

        /* ---------- Body ---------- */

        h1.section {
            font-size: 14pt;
            color: {{ $branding['primary_colour'] }};
            border-bottom: 0.8pt solid {{ $branding['accent_colour'] }};
            padding-bottom: 2mm;
            margin: 0 0 5mm 0;
        }

        /* A heading never sits alone at the foot of a page. */
        h1.section, h2 { page-break-after: avoid; }

        /* An empty inline anchor produces no frame in dompdf, so it registered
           no destination and every contents link went nowhere. */
        a[name] { display: block; }

        h2 { font-size: 11pt; color: {{ $branding['primary_colour'] }}; margin: 7mm 0 2.5mm 0; }

        p { margin: 0 0 3mm 0; }

        .section-block { page-break-inside: auto; }
        .section-block + .section-block { margin-top: 7mm; }
        .section-block + .section-break { margin-top: 0; }
        .section-break { page-break-before: always; }

        /* Follows on from the previous section instead of taking a new page. */
        .section-block + .section-flow { margin-top: 9mm; }

        /* Short blocks that read as one thing and must not be cut in half. */
        .keep { page-break-inside: avoid; }

        table.data {
            width: 100%;
            border-collapse: collapse;
            font-size: 8pt;
            margin-bottom: 5mm;
        }

        /* Columns take the widths their header cells give them (percentages
           summing to 100). Auto layout squeezed the one column without a width
           and ran wide tables off the page. */
        table.fixed { table-layout: fixed; }
        table.fixed td, table.fixed th { overflow-wrap: break-word; }

        table.data thead th {
            background: {{ $branding['primary_colour'] }};
            color: #ffffff;
            text-align: left;
            padding: 2mm 1.5mm;
            font-weight: bold;
        }

        table.data tbody td {
            padding: 1.8mm 1.5mm;
            border-bottom: 0.4pt solid #e4e8ec;
            vertical-align: top;
        }

        table.data tbody tr:nth-child(even) td { background: #f8f9fb; }

        table.data th.num, table.data td.num { text-align: right; }
        table.data td.num, table.data .nowrap { white-space: nowrap; }
        table.data th.num + th, table.data td.num + td { padding-left: 3mm; }
        table.data td.wrap { white-space: normal; }
        table.data th { vertical-align: bottom; }

        /* Repeat the header row when a table spans pages. */
        thead { display: table-header-group; }
        tr { page-break-inside: avoid; }
        /* Never strand a header at the foot of a page: dompdf then treats the
           header as already split off and repeats it on no later page. */
        thead tr { page-break-after: avoid; }

        /* Gutters are white cell borders, not border-spacing: spacing also
           insets the outer edges, so the tiles never lined up with the tables
           and headings beneath them. */
        .kpi-grid { width: 100%; border-collapse: separate; border-spacing: 0; table-layout: fixed; margin-bottom: 6mm; }
        .kpi {
            background: #f4f6f8;
            border-left: 1mm solid {{ $branding['primary_colour'] }};
            padding: 3mm;
            width: 23.7%;
            vertical-align: top;
        }
        .kpi-gap { width: 1.7%; padding: 0; }
        .kpi .label { font-size: 7.5pt; color: #5b6773; text-transform: uppercase; letter-spacing: 0.3pt; }
        .kpi .value { font-size: 16pt; font-weight: bold; color: {{ $branding['primary_colour'] }}; }
        .kpi .note { font-size: 7pt; color: #8b95a1; background: transparent; border: 0; padding: 0; margin: 0; }

        .badge {
            display: inline-block;
            padding: 0.6mm 2mm;
            border-radius: 2mm;
            font-size: 7pt;
            font-weight: bold;
            white-space: nowrap;
        }
        .badge-critical { background: #fbe4e4; color: #a02222; }
        .badge-high     { background: #fdecdc; color: #9c4c10; }
        .badge-medium   { background: #fdf5d9; color: #8a6a10; }
        .badge-low      { background: #e2f2e6; color: #1f5f33; }

        .muted { color: #8b95a1; }
        .empty {
            padding: 6mm;
            text-align: center;
            color: #8b95a1;
            background: #f8f9fb;
            font-size: 8.5pt;
        }

        .note {
            font-size: 7.5pt;
            color: #5b6773;
            background: #f4f6f8;
            padding: 2.5mm 3mm;
            border-left: 0.8mm solid #c3ccd6;
            margin-bottom: 4mm;
        }
    </style>
</head>
<body>

<div id="page-header">
    <table class="running"><tr>
        <td style="width: 45%;">{{ \Illuminate\Support\Str::limit($branding['organization_name'], 90) }}</td>
        <td class="right">{{ \Illuminate\Support\Str::limit($title.(empty($periodLabel) ? '' : ' — '.$periodLabel), 100) }}</td>
    </tr></table>
</div>

<div id="page-footer">
    <table class="running"><tr>
        <td style="width: 75%;">Generated {{ $generatedAt->format('d M Y H:i') }}@if (! empty($generatedBy)) by {{ $generatedBy }}@endif</td>
        {{-- "Page X of Y" is stamped here by the renderer. --}}
        <td class="right"></td>
    </tr></table>
</div>

{{-- ---------------------------------------------------------------- Cover --}}
<div class="cover">
    <div class="cover-rule"></div>

    <div class="cover-inner">

    @if ($branding['logo'])
        <img src="{{ $branding['logo'] }}" class="cover-logo" alt="">
    @endif

    <div class="cover-org">{{ $branding['organization_name'] }}</div>
    <div class="cover-org-meta">
        @php
            $orgMeta = array_filter([
                $branding['institution_type'] ? ucwords(str_replace('_', ' ', $branding['institution_type'])) : null,
                $branding['cbn_institution_code'] ? 'CBN code '.$branding['cbn_institution_code'] : null,
                $branding['rc_number'] ? 'RC '.$branding['rc_number'] : null,
            ]);
        @endphp
        {{ implode(' · ', $orgMeta) }}
    </div>

    <div class="cover-title">{{ $title }}</div>
    @if (! empty($subtitle))
        <div class="cover-subtitle">{{ $subtitle }}</div>
    @endif

    <div class="cover-stamp">
        <table>
            @if (! empty($periodLabel))
                <tr><td class="label">Reporting period</td><td>{{ $periodLabel }}</td></tr>
            @endif
            {{-- The as-at date is the position the content describes. It is
                 deliberately separate from the generated-at timestamp: a pack
                 run in April for the March position must say March. --}}
            <tr>
                <td class="label">Position as at</td>
                <td>{{ ($periodAsAt ?? $generatedAt)->format('d F Y') }}</td>
            </tr>
            <tr><td class="label">Generated</td><td>{{ $generatedAt->format('d F Y \a\t H:i') }}</td></tr>
            @if (! empty($generatedBy))
                <tr><td class="label">Generated by</td><td>{{ $generatedBy }}</td></tr>
            @endif
            {{-- Preparer and reviewer are named separately from "generated by"
                 because a supervisory return is signed by two people and the
                 person who pressed the button is frequently neither. An
                 unreviewed return says so rather than leaving the row off,
                 which would read as though review had happened. --}}
            @if (! empty($preparedBy))
                <tr><td class="label">Prepared by</td><td>{{ $preparedBy }}</td></tr>
            @endif
            @if (! empty($reviewedBy))
                <tr><td class="label">Reviewed by</td><td>{{ $reviewedBy }}</td></tr>
            @elseif (! empty($reviewRequired))
                <tr><td class="label">Reviewed by</td><td>Not reviewed</td></tr>
            @endif
            @if (! empty($version))
                <tr><td class="label">Version</td><td>{{ $version }}</td></tr>
            @endif
        </table>
    </div>

    {{-- Filter provenance. AC-13 requires the export to reconcile row for row
         to the filtered view it came from, and a reader cannot check that
         without being told which filters were applied. "All records" is
         printed explicitly rather than omitted: a blank here is indis-
         tinguishable from a filter nobody bothered to record. --}}
    @if (! empty($provenance))
        <div class="cover-stamp" style="margin-top: 6mm;">
            <table>
                <tr><td class="label" colspan="2"><strong>View this export was taken from</strong></td></tr>
                @foreach ($provenance as $label => $value)
                    <tr><td class="label">{{ $label }}</td><td>{{ $value }}</td></tr>
                @endforeach
            </table>
        </div>
    @endif

    <div class="cover-confidential">
        <strong>Confidential.</strong> This document contains {{ $branding['organization_name'] }} risk management
        information and is intended only for its named recipients. Figures are drawn from the risk register as at the
        position date above and will move as the register is updated.
    </div>
    </div>
</div>

{{-- ------------------------------------------------------------- Contents --}}
@php
    $inlineContents = 6;
    $contentsCount = count($sections ?? []);
@endphp
@if ($contentsCount > 1)
    <div class="contents {{ $contentsCount > $inlineContents ? 'contents-page' : '' }}">
        <h1 class="section">Contents</h1>
        <ol>
            @foreach ($sections as $section)
                <li><a href="#{{ $section['anchor'] }}">{{ $section['title'] }}</a></li>
            @endforeach
        </ol>
    </div>
@endif

{{-- ----------------------------------------------------------------- Body --}}
@yield('body')

</body>
</html>
