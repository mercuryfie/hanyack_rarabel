@extends('web.template.layout_pop')
@section('content')

{{-- 거래명세서 (기간별 거래내역) — 약재 거래내역에서 체크한 거래를 출력.
     Data: HerbPharmController::HerbStatement().
     출력: control.js printWindow('org_area') 는 #org_area 안쪽 HTML만 새 창에 복사하므로,
     모양에 필요한 스타일은 전부 #org_area 안의 <style> 에 둔다 (바깥 클래스에 기대지 않음).
     여러 장: 행을 A4 가로 한 장 분량(ROWS_PER_PAGE)씩 나눠 장마다 제목·조건·머리 행·쪽 번호를 다시 찍고,
     장 사이는 강제로 넘긴다. 합계표는 마지막 장(데이터가 있는 장)에 붙인다. --}}
@php
    // A4 가로(여백 10mm → 인쇄 높이 약 718px): 머리말 ~100px + 머리 행·18행 x 24px(456px) + 합계표 ~126px ≈ 682px.
    // 그래서 마지막 장이 18행이어도 합계표가 같은 장에 들어간다 (합계만 있는 빈 장을 만들지 않는다).
    $rowsPerPage = 18;
    $pages = array_chunk($body['rows'], $rowsPerPage) ?: [[]];
    $pageCount = count($pages);
@endphp
<div class="herb_statement_wrap">
    <div id="org_area">
        <style>
            .hs-doc { font-family: 'Noto Sans KR', 'Malgun Gothic', sans-serif; font-size: 13px; color: #111;
                      -webkit-print-color-adjust: exact; print-color-adjust: exact; }
            .hs-doc * { box-sizing: border-box; }
            .hs-doc p { margin: 0; }
            .hs-page + .hs-page { margin-top: 40px; padding-top: 30px; border-top: 1px dashed #bbb; } /* 화면: 장 구분 */
            .hs-title { font-size: 22px; font-weight: 600; text-align: center; border: 1px solid #000; padding: 6px 0; }
            .hs-issuer { text-align: center; margin-top: 6px; }
            .hs-info { display: flex; justify-content: space-between; align-items: flex-end; margin: 14px 0 6px; }
            .hs-info .hs-cond span + span, .hs-info .hs-right span + span { margin-left: 18px; }
            .hs-table, .hs-sum { border-collapse: collapse; }
            .hs-table { width: 100%; }
            .hs-table th, .hs-table td, .hs-sum th, .hs-sum td {
                border: 1px solid #000; height: 30px; padding: 3px 6px; font-size: 12px; text-align: center; word-break: keep-all; }
            .hs-table th, .hs-sum th { background: #f2f2f2; font-weight: 600; }
            .hs-table td.num, .hs-sum td.num { text-align: right; font-variant-numeric: tabular-nums; white-space: nowrap; }
            .hs-table td.nowrap { white-space: nowrap; }
            .hs-sum-wrap { display: flex; justify-content: flex-end; margin-top: 18px; }
            .hs-sum { width: 460px; }
            .hs-sum caption { caption-side: top; text-align: left; font-weight: 600; padding-bottom: 6px; }
            .hs-sum col.c-label { width: 110px; }
            .hs-sum col.c-cnt { width: 60px; }
            .hs-sum tr.total td { font-weight: 700; background: #fafafa; border-top: 2px solid #000; }
            @media print {
                @page { size: A4 landscape; margin: 10mm; }
                body { margin: 0; }
                .hs-page + .hs-page { margin-top: 0; padding-top: 0; border-top: 0; }
                .hs-page { page-break-after: always; break-after: page; }
                .hs-page:last-child { page-break-after: auto; break-after: auto; }
                .hs-title { font-size: 20px; padding: 4px 0; }
                .hs-info { margin: 10px 0 4px; }
                .hs-table th, .hs-table td, .hs-sum th, .hs-sum td { font-size: 11px; height: 24px; padding: 1px 4px; }
                .hs-sum-wrap { margin-top: 10px; }
                .hs-sum caption { padding-bottom: 3px; }
                .hs-table tr, .hs-sum, .hs-sum-wrap { page-break-inside: avoid; break-inside: avoid; }
            }
        </style>

        <div class="hs-doc">
            @foreach ($pages as $p => $pageRows)
                <section class="hs-page" data-page="{{ $p + 1 }}">
                    <p class="hs-title">기간별 거래내역</p>
                    <p class="hs-issuer">발행처: {{ $body['issuer'] }}</p>

                    <div class="hs-info">
                        <p class="hs-cond">
                            <span>대상: {{ $body['target'] }}</span>
                            <span>구분: {{ $body['stype'] }}</span>
                            @if ($body['skey'] !== '')
                                <span>약재명: {{ $body['skey'] }}</span>
                            @endif
                        </p>
                        <p class="hs-right">
                            <span>보고기간: {{ $body['period'] }}</span>
                            <span class="hs-pageno">페이지 {{ $p + 1 }} / {{ $pageCount }}</span>
                        </p>
                    </div>

                    <table class="hs-table">
                        <thead>
                        <tr>
                            <th>일자</th>
                            <th>구분</th>
                            <th>계정과목</th>
                            <th>품목명</th>
                            <th>원산지</th>
                            <th>거래처</th>
                            <th>포장단위</th>
                            <th>총 무게</th>
                            <th>단가(원)</th>
                            <th>금액</th>
                            <th>세액</th>
                            <th>합계금액</th>
                            <th>거래코드</th>
                        </tr>
                        </thead>
                        <tbody>
                        @forelse ($pageRows as $r)
                            <tr>
                                <td class="nowrap">{{ $r['date'] }}</td>
                                <td class="nowrap">{{ $r['type'] }}</td>
                                <td class="nowrap">{{ $r['account'] }}</td>
                                <td>{{ $r['name'] }}</td>
                                <td>{{ $r['origin'] }}</td>
                                <td>{{ $r['vendor'] }}</td>
                                <td class="nowrap">{{ $r['unit'] }}</td>
                                <td class="num">{{ $r['weight'] }}</td>
                                <td class="num">{{ number_format($r['unit_price']) }}</td>
                                <td class="num">{{ number_format($r['amount']) }}</td>
                                <td class="num">{{ $r['tax'] ? number_format($r['tax']) : '-' }}</td>
                                <td class="num">{{ number_format($r['sum']) }}</td>
                                <td class="nowrap">{{ $r['tcode'] }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="13">조회 기간에 거래 내역이 없습니다.</td></tr>
                        @endforelse
                        </tbody>
                    </table>

                    @if ($p === $pageCount - 1)
                        <div class="hs-sum-wrap">
                            <table class="hs-sum">
                                <caption>합계</caption>
                                <colgroup><col class="c-label"><col class="c-cnt"><col><col><col></colgroup>
                                <thead>
                                <tr>
                                    <th>구분</th>
                                    <th>건수</th>
                                    <th>금액</th>
                                    <th>세액</th>
                                    <th>합계금액</th>
                                </tr>
                                </thead>
                                <tbody>
                                @foreach ($body['totals'] as $t)
                                    <tr>
                                        <td>{{ $t[0] }} ({{ $t[1] }})</td>
                                        <td class="num">{{ number_format($t['cnt']) }}</td>
                                        <td class="num">{{ number_format($t['amount']) }}</td>
                                        <td class="num">{{ $t['tax'] ? number_format($t['tax']) : '-' }}</td>
                                        <td class="num">{{ number_format($t['sum']) }}</td>
                                    </tr>
                                @endforeach
                                <tr class="total">
                                    <td>계</td>
                                    <td class="num">{{ number_format($body['grand']['cnt']) }}</td>
                                    <td class="num">{{ number_format($body['grand']['amount']) }}</td>
                                    <td class="num">{{ $body['grand']['tax'] ? number_format($body['grand']['tax']) : '-' }}</td>
                                    <td class="num">{{ number_format($body['grand']['sum']) }}</td>
                                </tr>
                                </tbody>
                            </table>
                        </div>
                    @endif
                </section>
            @endforeach
        </div>
    </div>

    <div class="btn_box flexType1 mt20">
        <button type="button" class="btn btntype7 mr10" onclick="g_close();">닫기</button>
        <button type="button" class="btn printOpen btntype8" id="applyPrintBtn" onclick="printWindow('org_area');">출력</button>
    </div>
</div>

@endsection
