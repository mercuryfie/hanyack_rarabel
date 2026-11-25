@extends('web.template.layout_mypage_phar')
@section('content')
@php
    // 주문내역 (Mypharm/orderList) and 영업주문내역 (Mypharm/salesOrderList, 수기주문만 + 영업사원 filter) share this view.
    $salesMode = ! empty($body['salesMode']);
@endphp
<script src="<?=URL_PHARM_ASSETS?>/orderListPharm_Do.js?rnd=<?=rand();?>"></script>
<style>
    /* 주문내역 구분 column: 수기주문 badge + 영업사원 */
    .olp_conkol .ortype_manual { display: inline-block; padding: 1px 6px; border-radius: 4px; background: #fff3e0; color: #e65100; font-size: 12px; font-weight: 600; }
    .olp_conkol .ortype_sales { color: #8d8d8d; font-size: 12px; }
    /* 검색 영역 두 줄 */
    .olp_conkol .olp_filter { display: flex; flex-direction: column; gap: 8px; padding: 12px 14px; border: 1px solid #e5e5e5; border-radius: 6px; background: #fafafa; }
    .olp_conkol .olp_row { display: flex; justify-content: space-between; align-items: center; gap: 10px; flex-wrap: wrap; }
    .olp_conkol .olp_group { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }
    .olp_conkol .olp_label { width: 32px; color: #5c5c5c; font-size: 14px; font-weight: 600; }
    .olp_conkol .olp_filter .input_search {
        width: 260px; height: 32px; padding: 0 10px; box-sizing: border-box;
        border: 1px solid #b5b5b5; border-radius: 5px; background-color: #fff; color: #333;
    }
    .olp_conkol .olp_filter .input_search::placeholder { color: #9a9a9a; }
    .olp_conkol .olp_filter .input_search:hover { border-color: #8d8d8d; }
    .olp_conkol .olp_filter .input_search:focus { outline: none; border-color: var(--main-color, #00a06a); box-shadow: 0 0 0 2px rgba(0, 160, 106, 0.15); }
    .olp_conkol .olp_filter .select_type { min-width: 120px; }
    /* 목록 바로 위: 총 건수 + 한 화면 출력 개수 */
    .olp_conkol .olp_listbar { display: flex; justify-content: space-between; align-items: center; margin: 4px 0 8px; }
    .olp_conkol .olp_total { color: #5c5c5c; font-size: 14px; }
    .olp_conkol .olp_total strong { color: #333; }
    .olp_conkol .olp_listbar .select_type { height: 30px; min-width: 120px; }
    .olp_conkol .olp_subtitle { margin-left: 8px; color: #8d8d8d; font-size: 13px; font-weight: normal; }
</style>
<section class="merright">
    <div class="merright1-0">
    </div>
    <div class="common_list_wrap olp_conkol ">
        @if ($salesMode)
            <p class="main_title mb10">영업주문내역 <span class="olp_subtitle">수기로 등록한 주문만 표시합니다.</span></p>
            <input type="hidden" id="manualOnly" value="1">
        @endif
        {{-- 검색 영역: 1줄 = 기간, 2줄 = (영업사원)·탕전실·상태·검색어·조회 + 수기주문등록(주문내역만) (ids/classes used by orderListPharm_Do.js kept).
             한 화면 출력 개수(#pCnt)는 목록 바로 위(총 N건 옆)에 있다. --}}
        <div class="olp_filter mb10">
            <div class="olp_row">
                <div class="olp_group">
                    <span class="olp_label">기간</span>
                    <div class="period_box flexType2">
                        <a href="#" role="button"  class="period active">오늘</a>
                        <a href="#" role="button"  class="period">1주일</a>
                        <a href="#" role="button" class="period">3개월</a>
                        <a href="#" role="button" class="period">6개월</a>
                    </div>
                    <div class="input_period_box flexType3">
                        <input type="date" class="input_date" name="sdate" id="sdate">
                        <p class="dash">-</p>
                        <input type="date" class="input_date" name="edate" id="edate">
                    </div>
                </div>
            </div>
            <div class="olp_row">
                <div class="olp_group">
                    <span class="olp_label">검색</span>
                    @if ($salesMode)
                        <select name="salesUid" id="salesUid" class="select_type" title="영업사원">
                            <option value="">전체 영업사원</option>
                            <option value="0">관리자 (영업사원 없음)</option>
                            @foreach ($body['reps'] as $r)
                                <option value="{{ $r['uid'] }}">{{ $r['name'] }} ({{ $r['userid'] }}){{ (int) $r['is_use'] === 1 ? '' : ' - 미승인' }}</option>
                            @endforeach
                        </select>
                    @endif
                    <select name="cfcode" id="cfcode" class="select_type">
                        <option value="">전체탕전실</option>
                        <?=$body['decoc'];?>
                    </select>
                    <select name="deliStatus" id="deliStatus" class="select_type">
                        <option value="0">전체상태</option>
                        <option value="1">미확인</option>
                        <option value="2">출하처리</option>
                        <option value="3">발송처리</option>
                        <option value="4">발송완료</option>
                    </select>
                    <input type="search" id="skey" name="skey" placeholder="주문번호 또는 약재명 입력하세요" class="input_search">
                    <button class="btnType32-1 active" name="btnOSearch" id="btnOSearch">조회</button>
                </div>
                @unless ($salesMode)
                    {{-- 수기주문등록은 주문내역에서만 (영업주문내역은 조회 전용) --}}
                    <div class="olp_group">
                        <button type="button" class="btnType32-1" id="btnManualOrder" onclick="Livewire.dispatch('manual-order-open')">수기주문등록</button>
                    </div>
                @endunless
            </div>
        </div>
        <div class="olp_listbar">
            <span class="olp_total">총 <strong id="olpTotal">0</strong>건</span>
            <select name="pCnt" id="pCnt" class="select_type typ2" title="한 화면 출력 개수">
                <option value="30" selected>30개씩 보기</option>
                <option value="50">50개씩 보기</option>
                <option value="100">100개씩 보기</option>
            </select>
        </div>

        <table class="common_table">
            <thead>
                <tr>
                    <th class="merlirow">상태</th>
                    <th class="merlirow">주문번호</th>
                    <th class="merlirow">{{ $salesMode ? '영업사원' : '구분' }}</th>
                    <th class="merlirow">업체명</th>
                    <th class="merlirow">약재명</th>
                    <th class="merlirow">원산지</th>
                    <th class="merlirow">단위</th>
                    <th class="merlirow">무게</th>
                    <th class="merlirow">단위가격</th>
                    <th class="merlirow">근당가격</th>
                    <th class="merlirow">구매량</th>
                    <th class="merlirow">총가격</th>
                    <th class="merlirow">현 재고량</th>
                    <th class="merlirow">주문일자</th>
                    <th class="merlirow">출하요청일</th>
                    <th class="merlirow">주문확인</th>
                </tr>
            </thead>
            <tbody id="orderList">

            </tbody>

        </table>

        <div class="main1-1">
            <div class="merbox">
            </div>

            <div class="common_page_box flexType1" id="pageArea" data-page="1" >
            </div>
        </div>
    </div>

    @unless ($salesMode)
        {{-- 수기주문등록 pop-up (App\Livewire\Pharm\ManualOrder) --}}
        <livewire:pharm.manual-order />
    @endunless
</section>
@endsection
