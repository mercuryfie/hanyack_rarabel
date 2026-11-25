{{-- 생산 내역 목록. Component: App\Livewire\Pharm\ProdList --}}
<div>
    <div class="area area2">
        <table class="common_table">
            <thead>
            <tr>
                <th class="row h_code">생산코드</th>
                <th class="row h_code">제조번호</th>
                <th class="row">제조일자</th>
                <th class="row">소비기한</th>
                <th class="row">재고</th>
                <th class="row">상태</th>
                <th class="row">입/출고</th>
                <th class="row">입/출고내역</th>
                <th class="row">시험성적서</th>
                <th class="row btn">가격수정</th>
                <th class="row btn">바코드</th>
            </tr>
            </thead>
            {{-- id/name/data-* are used by the click handlers in prodList_Do.js --}}
            <tbody id="dataList" wire:loading.class="loading">
            @forelse ($list as $item)
                <tr class="status" wire:key="prd-{{ $item['hp_code'] }}">
                    <td>{{ $item['hp_code'] }}</td>
                    <td>{{ $item['hn_batch_no'] }}</td>
                    <td>{{ $item['hn_product_date'] }}</td>
                    <td>{{ $item['hn_expired_date'] }}</td>
                    <td>{{ $item['latest_total'] ?? 0 }}개</td>
                    <td><p class="status">{{ $item['is_del'] == 0 ? '활성화' : '비활성화' }}</p></td>
                    <td>
                        <div class="flexType1">
                            <button type="button" class="btnType1 mr5" name="InProduct" data-hpcode="{{ $item['hp_code'] }}">입고</button>
                            <button type="button" class="btnType1" name="OutProduct" data-hpcode="{{ $item['hp_code'] }}">출고</button>
                        </div>
                    </td>
                    <td>
                        <button type="button" class="btnType1 mr5" name="btnPrdLog" data-hpcode="{{ $item['hp_code'] }}" data-hncode="{{ $item['fk_hncode'] }}">
                            <i class="fa-solid fa-ellipsis-vertical"></i>
                        </button>
                    </td>
                    <td>
                        <button type="button" class="btnType1" name="btnPrdExam" data-hpcode="{{ $item['hp_code'] }}">
                            <i class="fa-solid fa-file"></i>
                        </button>
                    </td>
                    <td>
                        <button type="button" class="btnType1" name="btnEditPrice" data-hpcode="{{ $item['hp_code'] }}">
                            <i class="fa-solid fa-pencil"></i>
                        </button>
                    </td>
                    <td>
                        <button type="button" class="btnType1" name="btnPrdBarcode" data-code="{{ $item['hp_code'] }}">
                            <i class="fa-solid fa-barcode"></i>
                        </button>
                    </td>
                </tr>
            @empty
                <tr><td colspan="12">데이터가 없습니다.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>

    {{-- Same markup as control.js Make_Page_Html('simple'), but each button calls goPage() in PHP. --}}
    <div class="common_page_box flexType1" id="pageArea">
        @if ($total > 0)
            @php($arrowStyle = 'min-width:auto; width:auto; padding:0 3px; border:none; background:transparent;')
            <div class="page_box flexType1">
                @if ($page > 1)
                    <button type="button" class="page flexType1 page_arrow" style="{{ $arrowStyle }}" wire:click="goPage(1)" title="맨 처음">
                        <i class="fa-solid fa-angles-left"></i>
                    </button>
                    <button type="button" class="page flexType1 page_arrow" style="{{ $arrowStyle }}" wire:click="goPage({{ $page - 1 }})" title="이전 페이지">
                        <i class="fa-solid fa-angle-left"></i>
                    </button>
                @endif

                @for ($p = $startPage; $p <= $endPage; $p++)
                    <button type="button" class="page flexType1" wire:click="goPage({{ $p }})">
                        <p @class(['page_p', 'active' => $p === $page])>{{ $p }}</p>
                    </button>
                @endfor

                @if ($page < $totalPage)
                    <button type="button" class="page flexType1 page_arrow" style="{{ $arrowStyle }}" wire:click="goPage({{ $page + 1 }})" title="다음 페이지">
                        <i class="fa-solid fa-angle-right"></i>
                    </button>
                    <button type="button" class="page flexType1 page_arrow" style="{{ $arrowStyle }}" wire:click="goPage({{ $totalPage }})" title="맨 끝">
                        <i class="fa-solid fa-angles-right"></i>
                    </button>
                @endif
            </div>
        @endif
    </div>
</div>
