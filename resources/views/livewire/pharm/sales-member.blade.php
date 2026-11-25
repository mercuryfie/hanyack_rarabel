{{-- 영업사원 관리. Component: App\Livewire\Pharm\SalesMember --}}
<div class="common_list_wrap sales_member_wrap">
    <style>
        /* .common_pop_conkol .lastArea is position:fixed (for fixed-height pop-ups); this one grows with errors. */
        .sales_member_pop .lastArea { position: static; transform: none; margin-top: 10px; }
        .sales_member_pop .sm_error { color: #e53935; font-size: 12px; margin: -6px 0 8px 125px; }
        .sales_member_wrap tr.sm_off td { color: #aaa; }
    </style>
    <p class="main_title mb10">영업사원 관리</p>

    <div class="area area1 mb10 flexType3">
        <div class="flexType2">
            <select class="select_type h32 mr10" id="sm_use" wire:model.live="useFilter">
                <option value="">전체</option>
                <option value="1">승인</option>
                <option value="0">미승인</option>
            </select>
            <span class="fontType1" id="sm_count">총 {{ number_format(count($list)) }}명</span>
        </div>
        <div class="flexType2">
            <input type="search" class="input_type2 h32 mr10" id="sm_skey" placeholder="이름·아이디·연락처 검색"
                   wire:model.live.debounce.300ms="skey">
            <button type="button" class="btnType32-1" id="sm_add" wire:click="create">영업사원 등록</button>
        </div>
    </div>

    <div class="area area2">
        <table class="common_table">
            <thead>
            <tr>
                <th class="nowrap">아이디</th>
                <th class="nowrap">이름</th>
                <th class="nowrap">연락처</th>
                <th class="nowrap">이메일</th>
                <th>메모</th>
                <th class="nowrap">등록일</th>
                <th class="nowrap">상태</th>
                <th class="nowrap">수정</th>
                <th class="nowrap">승인</th>
            </tr>
            </thead>
            <tbody id="sm_list">
            @forelse ($list as $row)
                <tr wire:key="sm-{{ $row['uid'] }}" @class(['sm_off' =>(int) $row['is_use'] !== 1])>
                    <td>{{ $row['userid'] }}</td>
                    <td>{{ $row['name'] }}</td>
                    <td>{{ $row['mobile'] }}</td>
                    <td>{{ $row['email'] }}</td>
                    <td class="tal">{{ $row['memo'] }}</td>
                    <td class="nowrap">{{ substr((string) $row['indate'], 0, 10) }}</td>
                    <td class="nowrap">{{ (int) $row['is_use'] === 1 ? '승인' : '미승인' }}</td>
                    <td><button type="button" class="btnType32" wire:click="edit({{ (int) $row['uid'] }})">수정</button></td>
                    <td>
                        <button type="button" class="{{ (int) $row['is_use'] === 1 ? 'btnType32' : 'btnType32-1' }}" wire:click="toggleUse({{ (int) $row['uid'] }})"
                                wire:confirm="{{ (int) $row['is_use'] === 1 ? $row['name'] . ' 영업사원의 승인을 취소할까요?' : $row['name'] . ' 영업사원을 승인할까요?' }}">
                            {{ (int) $row['is_use'] === 1 ? '승인취소' : '승인' }}
                        </button>
                    </td>
                </tr>
            @empty
                <tr><td colspan="9">등록된 영업사원이 없습니다.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>

    @if ($showForm)
        <div class="common_pop_wrap add_vendor_wrap" id="pop_SalesMember" style="display:block" wire:keydown.escape.window="closeForm">
            <form class="common_pop_conkol add_vendor_con sales_member_pop" style="height:auto; padding-bottom:20px" wire:submit="save">
                <div class="area area1 flexType1 mb20">
                    <p class="pop_head_title">{{ $editUid === null ? '영업사원 등록' : '영업사원 수정' }}</p>
                    <i class="fa-solid fa-xmark" wire:click="closeForm" style="cursor:pointer"></i>
                </div>
                <div class="area flexType2 mb10">
                    <p class="must"></p>
                    <p class="cat">아이디</p>
                    @if ($editUid === null)
                        <input type="text" class="input_type" id="sm_userid" wire:model="form.userid" maxlength="20" autocomplete="off">
                    @else
                        <input type="text" class="input_type" id="sm_userid" value="{{ $form['userid'] }}" disabled>
                    @endif
                </div>
                @error('form.userid') <p class="sm_error">{{ $message }}</p> @enderror
                <div class="area flexType2 mb10">
                    <p class="{{ $editUid === null ? 'must' : 'notmust' }}"></p>
                    <p class="cat">비밀번호</p>
                    <input type="password" class="input_type" id="sm_passwd" wire:model="form.passwd" maxlength="50" autocomplete="new-password"
                           placeholder="{{ $editUid === null ? '' : '바꿀 때만 입력' }}">
                </div>
                @error('form.passwd') <p class="sm_error">{{ $message }}</p> @enderror
                <div class="area flexType2 mb10">
                    <p class="must"></p>
                    <p class="cat">이름</p>
                    <input type="text" class="input_type" id="sm_name" wire:model="form.name" maxlength="50">
                </div>
                @error('form.name') <p class="sm_error">{{ $message }}</p> @enderror
                <div class="area flexType2 mb10">
                    <p class="notmust"></p>
                    <p class="cat">연락처</p>
                    <input type="text" class="input_type" id="sm_mobile" wire:model="form.mobile" maxlength="15" placeholder="010-1234-5678">
                </div>
                @error('form.mobile') <p class="sm_error">{{ $message }}</p> @enderror
                <div class="area flexType2 mb10">
                    <p class="notmust"></p>
                    <p class="cat">E-mail</p>
                    <input type="text" class="input_type" id="sm_email" wire:model="form.email" maxlength="50">
                </div>
                @error('form.email') <p class="sm_error">{{ $message }}</p> @enderror
                <div class="area flexType2-1 mb10">
                    <p class="notmust"></p>
                    <p class="cat">메모</p>
                    <textarea id="sm_memo" rows="4" wire:model="form.memo" maxlength="256"></textarea>
                </div>
                @error('form.memo') <p class="sm_error">{{ $message }}</p> @enderror
                <div class="area flexType2 mb20">
                    <p class="notmust"></p>
                    <p class="cat">승인</p>
                    <label><input type="checkbox" id="sm_is_use" wire:model="form.is_use"> 승인</label>
                </div>
                <div class="lastArea flexType1">
                    <button type="button" class="btnType32 mr10" wire:click="closeForm">취소</button>
                    <button type="submit" class="btnType32-1" id="sm_save" wire:loading.attr="disabled">확인</button>
                </div>
            </form>
        </div>
    @endif

    @script
    <script>
        // 등록·수정·승인 결과는 페이지에 띄우지 않고 alert로 알린다 (SalesMember::alert()).
        $wire.on('sales-member-alert', ({ message }) => alert(message));
    </script>
    @endscript
</div>
