{{-- 전체 약재 목록. Component: App\Livewire\Master\HerbList --}}
@php
    $won = fn ($v) => is_numeric($v) ? number_format((float) $v) : '0';
@endphp
<div class="herbList_boxli6">
    <p class="headTitle">전체 약재 목록 <span class="totalCnt">({{ number_format($total) }})</span></p>
    <div class="btnBox btnBox1 flexType6">
        <div class="right"></div>
    </div>

    <div class="btnBox btnBox2 flexType3">
        <div class="left">
            <input type="search" id="search_name" name="search_name" class="inputType240 mr10"
                   placeholder="약재명을 검색하십시오"
                   wire:model="searchInput" wire:keydown.enter.prevent="search">
            <button type="button" class="btn_secondary" id="btnSearch" name="btnSearch" wire:click="search">검색</button>
        </div>
        {{-- 승인/승인취소/반려: herbListMaster_Do.js reads the checked okCheck boxes --}}
        <div class="right">
            <button type="button" class="btn_primary mr10" id="yakApprove" name="yakApprove">승인</button>
            <button type="button" class="btn_secondary mr10" id="yakCancel" name="yakCancel">승인취소</button>
            <button type="button" class="btn_secondary mr10" id="yakReject" name="yakReject">반려하기</button>
            <button type="button" id="btn_cancle" name="btn_cancle" class="btn_secondary">초기화</button>
        </div>
    </div>

    <div class="herbList_box28f">
        <table class="merlitable herblist_tableq3vv">
            <tr>
                <td class="merlirow giveDataid">
                    <input type="checkbox" data-id="" data-column="1" class="selectAll">
                </td>
                <td class="merlirow">상태</td>
                <td class="merlirow">생산코드</td>
                <td class="merlirow">제약사</td>
                <td class="merlirow">약재명</td>
                <td class="merlirow">본초명</td>
                <td class="merlirow">원산지</td>
                <td class="merlirow">구분</td>
                <td class="merlirow">가공방법</td>
                <td class="merlirow">포장단위(g)</td>
                <td class="merlirow herbList_boxfxp">
                    <div class="buyingInfo">
                        <p class="category">일반구매</p>
                        <div class="subCategory flexType1">
                            <p class="buyType">근당가격</p>
                            <p class="buyType">포장가격</p>
                        </div>
                    </div>
                </td>
                <td class="merlirow herbList_boxfxp">
                    <div class="buyingInfo">
                        <p class="category">정기구독</p>
                        <div class="subCategory flexType1">
                            <p class="buyType">구독기간</p>
                            <p class="buyType">근당가격</p>
                            <p class="buyType">포장가격</p>
                        </div>
                    </div>
                </td>
                <td class="merlirow">노출영역</td>
                <td class="merlirow">판매상태</td>
                <td class="merlirow">더보기</td>
            </tr>

            <tbody id="herbList" name="herbList" wire:loading.class="loading">
            @forelse ($list as $el)
                @php([$statusLabel, $statusColor] = $el['status'])
                <tr id="line_{{ $el['sn'] }}" wire:key="herb-{{ $el['sn'] }}">
                    <td class="giveDataid">
                        <input type="checkbox" name="okCheck" class="approvalCheckbox column-1"
                               data-id="{{ $el['hn_code'] }}" data-status="{{ $el['hn_isok'] }}">
                    </td>
                    <td class="authStatus" id="auth_{{ $el['sn'] }}" @if ($statusColor) style="color:{{ $statusColor }};" @endif>{{ $statusLabel }}</td>
                    <td>{{ $el['hn_code'] }}</td>
                    <td>{{ $el['mi_name'] }}</td>
                    <td>{{ $el['hn_name'] }}</td>
                    <td>{{ $el['fk_mdname'] }}</td>
                    <td>{{ $el['n_value'] }}</td>
                    <td>{{ $el['t1_value'] }}</td>
                    <td>{{ $el['t2_value'] }}</td>
                    <td>{{ $el['w_name'] }}</td>
                    <td>
                        <div class="subCategory flexType1">
                            <p class="buyTypeData">{{ $won($el['price'][0]['hn_gPrice']) }}원</p>
                            <p class="buyTypeData">{{ $won($el['price'][0]['hn_pPrice']) }}원</p>
                        </div>
                    </td>
                    <td>
                        <div class="subCategory flexType1">
                            <p class="buyTypeData">{{ $won($el['price'][1]['hn_period']) }}개월</p>
                            <p class="buyTypeData">{{ $won($el['price'][1]['hn_gPrice']) }}원</p>
                            <p class="buyTypeData">{{ $won($el['price'][1]['hn_pPrice']) }}원</p>
                        </div>
                    </td>
                    <td>
                        <button type="button" class="btnType1" name="ctrBTn"
                                onclick="setEvent({{ Js::from($el['mi_name']) }}, {{ Js::from($el['hn_code']) }}, {{ Js::from($el['hn_name']) }});">설정</button>
                    </td>
                    <td>
                        @if ($el['hn_isok'] == 100)
                            <button type="button" name="btn_isok" id="btn_isok_{{ $el['sn'] }}" class="btnType1" data-sn="{{ $el['sn'] }}" data-isok="100">판매중</button>
                        @else
                            <button type="button" name="btn_isok" id="btn_isok_{{ $el['sn'] }}" class="btnType1" data-sn="{{ $el['sn'] }}" data-isok="0" style="color:red;">판매중지</button>
                        @endif
                    </td>
                    <td class="preview">
                        @if ($el['fname']['img'] !== '')
                            <i class="fa-regular fa-image" name="prevThum" onclick="imageload({{ Js::from($el['fname']['img']) }});"></i>
                        @endif
                        @if ($el['fname']['data'] !== '')
                            <i class="fa-regular fa-file" name="prevPDF" onclick="pdfload({{ Js::from($el['fname']['data']) }});"></i>
                        @endif
                        <i class="fa-solid fa-circle-info" onclick="go_itemDetail({{ Js::from($el['hn_code']) }});"></i>
                    </td>
                </tr>
            @empty
                <tr><td colspan="15">{{ $skey === '' ? '등록된 약재가 없습니다.' : '검색 결과가 없습니다.' }}</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>

    @if ($hasMore)
        <div class="moreListBox" wire:click="loadMore" style="cursor:pointer;">
            <button class="moreList" id="more" name="more" type="button">더보기</button>
            <i class="fa-solid fa-angle-down" id="more2" name="more2"></i>
        </div>
    @endif
</div>
