{{-- 수기주문등록 pop-up on 주문내역. Component: App\Livewire\Pharm\ManualOrder --}}
<div class="manual_order_root">
    @php
        $Pkg = fn (array $m) => (int) $m['hn_package_type'] === 2 ? '박스(' . (int) $m['hn_package_cnt'] . '팩)' : '팩';
    @endphp
    <style>
        .manual_order_pop { width: 860px; max-width: calc(100vw - 32px); max-height: calc(100vh - 40px); height: auto; padding: 16px 24px 20px; }
        .manual_order_pop .lastArea { position: static; transform: none; margin-top: 14px; }
        .manual_order_pop .mo_row { display: flex; align-items: center; gap: 10px; margin-bottom: 10px; flex-wrap: wrap; }
        .manual_order_pop .mo_cat { width: 90px; color: #5c5c5c; font-size: 14px; flex: none; }
        .manual_order_pop .mo_input { border: 1px solid #ccc; border-radius: 5px; height: 32px; padding: 0 6px; }
        .manual_order_pop .mo_error { color: #e53935; font-size: 12px; margin: -4px 0 8px 100px; white-space: pre-line; }
        /* 담은 약재 table: .common_table is only styled inside .common_list_wrap, so style it here. */
        .manual_order_pop .mo_table { width: 100%; border-collapse: collapse; font-size: 14px; border-top: 2px solid #5c5c5c; }
        .manual_order_pop .mo_table th, .manual_order_pop .mo_table td { border: 1px solid #ddd; height: 38px; padding: 0 10px; text-align: center; }
        .manual_order_pop .mo_table th { background: #f5f5f5; font-weight: 600; color: #333; white-space: nowrap; }
        .manual_order_pop .mo_table td.num { text-align: right; white-space: nowrap; }
        .manual_order_pop .mo_table td.name { text-align: left; }
        .manual_order_pop .mo_table td.empty { color: #8d8d8d; height: 60px; }
        .manual_order_pop .mo_table tfoot td { background: #fafafa; font-weight: 700; }
        .manual_order_pop .mo_table .btnType32 { height: 28px; padding: 0 10px; }
        /* 약재 검색: the 약재 등록 본초 search widget (.herbbox / .herbbtn1-1 / .herbbtn1-2 / .herboption),
           sized for the pop-up; the list overlays the rows below instead of pushing them down. */
        .manual_order_pop .mo_herbbox { width: 420px; margin: 0; position: relative; }
        .manual_order_pop .mo_herbbox .herbbtn1-1, .manual_order_pop .mo_herbbox .herbbtn1-1 > input { width: 100%; }
        .manual_order_pop .mo_herbbox .herbbtn1-1 > input { padding: 0 8px; }
        .manual_order_pop .mo_herbbox .herbbtn1-2 { display: flex; position: absolute; top: 40px; left: 0; width: 100%; height: auto; max-height: 220px; z-index: 40; }
        .manual_order_pop .mo_herbbox .herboption { width: 100%; flex: none; cursor: pointer; }
        .manual_order_pop .mo_herbbox .herboption.on { background: #e9f7ef; }
        .manual_order_pop .mo_herbbox .herboption .mo_opt_info { color: #aaa; font-size: 12px; margin-left: 6px; }
        .manual_order_pop .mo_herbbox .mo_empty { color: #8d8d8d; font-size: 13px; padding: 8px; text-align: center; }
        .manual_order_pop .mo_hint { color: #8d8d8d; font-size: 12px; }
        .manual_order_pop .mo_total { text-align: right; font-weight: 700; margin-top: 8px; }
    </style>

    @if ($showForm)
        <div class="common_pop_wrap" id="pop_ManualOrder" style="display:block" wire:keydown.escape.window="close">
            <div class="common_pop_conkol manual_order_pop">
                <div class="area area1 flexType1 mb20">
                    <p class="pop_head_title">수기주문등록</p>
                    <i class="fa-solid fa-xmark" wire:click="close" style="cursor:pointer"></i>
                </div>

                <div class="mo_row">
                    <p class="mo_cat">주문자</p>
                    <select class="mo_input" id="mo_sales" wire:model.live="salesUid">
                        <option value="">관리자 (영업사원 선택 안 함)</option>
                        @foreach ($reps as $r)
                            <option value="{{ $r['uid'] }}">{{ $r['name'] }} ({{ $r['userid'] }})</option>
                        @endforeach
                    </select>
                    @if (count($reps) === 0)
                        <span class="mo_hint">승인된 영업사원이 없어 관리자 주문으로 등록됩니다. (환경설정 &gt; 영업사원관리)</span>
                    @else
                        <span class="mo_hint">선택하지 않으면 관리자가 등록한 주문이 됩니다.</span>
                    @endif
                </div>
                @error('salesUid') <p class="mo_error">{{ $message }}</p> @enderror

                <div class="mo_row">
                    <p class="mo_cat">주문 탕전실</p>
                    <select class="mo_input" id="mo_cfcode" wire:model.live="cfcode">
                        <option value="">탕전실 선택</option>
                        @foreach ($decocs as $d)
                            <option value="{{ $d['mi_cfcode'] }}">{{ $d['mi_name'] }}</option>
                        @endforeach
                    </select>
                </div>
                @error('cfcode') <p class="mo_error">{{ $message }}</p> @enderror

                <div class="mo_row">
                    <p class="mo_cat">약재 검색</p>
                    <div class="herbbox mo_herbbox" x-on:click.outside="if ($wire.listOpen) $wire.closeList()">
                        <div class="herbbtn1-1">
                            <input type="search" class="searchInput" id="mo_skey" placeholder="약재명을 입력하세요." autocomplete="off"
                                   wire:model.live.debounce.300ms="skey" wire:keydown.escape.stop="closeList">
                            <button class="herbtoggle" type="button" id="mo_toggle" wire:click="toggleList" title="약재 목록">
                                <i class="fas fa-caret-down downbtn"></i>
                            </button>
                        </div>
                        @if ($listOpen)
                            <div class="herbbtn1-2" id="mo_result_list">
                                @forelse ($results as $m)
                                    <button type="button" class="herboption @if ($m['hn_code'] === $pickHn) on @endif" name="btnSelectMed"
                                            wire:key="mr-{{ $m['hn_code'] }}" wire:click="pick('{{ $m['hn_code'] }}')">{{ $m['hn_name'] }}[{{ $m['hn_code'] }}]<span class="mo_opt_info">{{ $m['w_name'] }} · {{ $Pkg($m) }} · {{ $m['price'] ? number_format($m['price']) . '원' : '가격 미등록' }}</span></button>
                                @empty
                                    <p class="mo_empty">검색된 약재가 없습니다.</p>
                                @endforelse
                            </div>
                        @endif
                    </div>
                    @if ($picked)
                        <span id="mo_picked">선택: <strong>{{ $picked['hn_name'] }}</strong>
                            ({{ $picked['w_name'] ?? '규격 없음' }} / {{ $Pkg($picked) }} / {{ $picked['price'] ? number_format($picked['price']) . '원' : '가격 미등록' }})</span>
                    @endif
                </div>
                @error('pickHn') <p class="mo_error">{{ $message }}</p> @enderror

                <div class="mo_row">
                    <p class="mo_cat">수량</p>
                    <input type="number" min="1" step="1" inputmode="numeric" class="mo_input" id="mo_qty" style="width:120px" placeholder="예: 2"
                           wire:model.live.debounce.300ms="qty" wire:keydown.enter.prevent="addLine">
                    <span id="mo_unit" style="min-width:32px">{{ $picked ? \App\Livewire\Pharm\ManualOrder::unitName($picked) : '-' }}</span>
                    <button type="button" class="btnType32" id="mo_add" wire:click="addLine">담기</button>
                    @if ($picked && $pickCalc)
                        <span class="mo_hint" id="mo_preview">→ {{ $picked['w_name'] }} {{ \App\Livewire\Pharm\ManualOrder::sizeLabel($pickCalc) }} · {{ number_format($pickCalc['amount']) }}원</span>
                    @endif
                </div>
                @error('qty') <p class="mo_error">{{ $message }}</p> @enderror

                <div class="mo_lines">
                    <table class="mo_table">
                        <colgroup>
                            <col><col style="width:70px"><col style="width:80px"><col><col style="width:100px"><col style="width:120px"><col style="width:70px">
                        </colgroup>
                        <thead>
                        <tr><th>약재명</th><th>규격</th><th>수량</th><th>주문 수량</th><th>팩당 가격</th><th>금액</th><th>삭제</th></tr>
                        </thead>
                        <tbody id="mo_lines">
                        @forelse ($rows as $row)
                            <tr wire:key="ml-{{ $row['line']['hn'] }}">
                                <td class="name">{{ $row['med']['hn_name'] ?? $row['line']['hn'] }}</td>
                                <td>{{ $row['med']['w_name'] ?? '-' }}</td>
                                <td>{{ number_format((int) $row['line']['qty']) }}{{ $row['med'] ? \App\Livewire\Pharm\ManualOrder::unitName($row['med']) : '' }}</td>
                                <td>{{ $row['calc'] ? \App\Livewire\Pharm\ManualOrder::sizeLabel($row['calc']) : $row['error'] }}</td>
                                <td class="num">{{ $row['med'] && $row['med']['price'] ? number_format($row['med']['price']) . '원' : '-' }}</td>
                                <td class="num">{{ number_format($row['amount']) }}원</td>
                                <td><button type="button" class="btnType32" wire:click="removeLine({{ $row['i'] }})">삭제</button></td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="empty">약재를 검색해 선택하고 수량을 입력한 뒤 [담기]를 누르세요.</td></tr>
                        @endforelse
                        </tbody>
                        <tfoot>
                        <tr><td colspan="5">합계</td><td class="num" id="mo_total">{{ number_format($total) }}원</td><td></td></tr>
                        </tfoot>
                    </table>
                    <p class="mo_hint">수량은 약재 포장 단위로 입력합니다. 개별 포장은 팩, 박스 포장은 박스(예: 600g·박스(15팩) 2박스 → 30팩, 18kg)</p>
                </div>
                @error('lines') <p class="mo_error" style="margin-left:0">{{ $message }}</p> @enderror

                <div class="lastArea flexType1">
                    <button type="button" class="btnType32 mr10" wire:click="close">취소</button>
                    <button type="button" class="btnType32-1" id="mo_submit" wire:click="submit" wire:loading.attr="disabled"
                            wire:confirm="수기주문을 등록할까요?">주문하기</button>
                </div>
            </div>
        </div>
    @endif

    @script
    <script>
        // 주문하기 결과: alert 후 주문내역 목록을 기존 조회 버튼으로 다시 불러온다.
        $wire.on('manual-order-saved', ({ message }) => {
            alert(message);
            $('#btnOSearch').trigger('click');
        });
    </script>
    @endscript
</div>
