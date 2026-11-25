{{-- 등급별 가격 설정. Component: App\Livewire\Pharm\GradePrice --}}
<div class="common_list_wrap grade_price_wrap">
    <div class="area area1">
        <p class="main_title mb10">등급별 가격 설정</p>
        <p class="fontType1 mb20">
            회원 등급별로 기준가에서 할인(−) 또는 증액(+)할 비율(%)입니다. 예: 10% 할인은 <strong>-10</strong>, 5% 증액은 <strong>5</strong>.
            상품리스트의 "가격 설정" 팝업과 같은 값을 씁니다.
        </p>
    </div>

    <form class="area area2" wire:submit="save">
        <table class="common_table">
            <thead>
            <tr>
                <th>등급</th>
                <th>비율(%)</th>
                <th>기준가 {{ number_format(\App\Livewire\Pharm\GradePrice::EXAMPLE_BASE) }}원일 때</th>
            </tr>
            </thead>
            <tbody>
            @foreach (\App\Livewire\Pharm\GradePrice::GRADES as $g)
                <tr wire:key="grade-{{ $g }}">
                    <td>등급 {{ strtoupper($g) }}</td>
                    <td>
                        <input type="number" step="1" min="-100" max="100" class="input_type3"
                               id="grade_{{ $g }}" wire:model.live.debounce.300ms="rates.{{ $g }}">
                        <span class="unit">%</span>
                        @error("rates.$g")
                            <p class="colorRed fontType1">{{ $message }}</p>
                        @enderror
                    </td>
                    <td id="example_{{ $g }}">
                        {{ $examples[$g] === null ? '-' : number_format($examples[$g]) . '원' }}
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>

        <div class="area lastArea flexType1 mt20">
            <button type="button" class="btnType32 mr10" wire:click="useDefaults">기본값으로</button>
            <button type="submit" class="btnType32-1" wire:loading.attr="disabled">저장</button>
        </div>
        @if ($saved)
            <p class="colorGreen mt10" id="gradeSaved">저장했습니다.</p>
        @endif
    </form>
</div>
