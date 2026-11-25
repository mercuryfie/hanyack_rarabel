# CI4 → Laravel 이식 인수인계

원본: `D:\Workspace\hanyack` (CodeIgniter 4, 건드리지 않음)
대상: `D:\Workspace\hanyack-laravel` (Laravel 12, PHP 8.2 / XAMPP)
최종 갱신: 2026-11-23

새 세션은 이 문서를 먼저 읽고 시작한다. 답변은 항상 한국어로.

---

## 1. 원칙

1. **1:1 이식 먼저, 리팩터링은 나중.** URL(대소문자 포함), 요청 파라미터, JSON 응답(`{"result","info","message"}`), 결과 코드(`NoLogin`, `Error001`…)를 CI4와 똑같이 유지한다. 기존 JS(`public/assets`)는 수정하지 않는다.
2. **CI4의 버그는 고치지 말고 기록한다** (§6). 단, 500 에러(0으로 나누기, 미정의 상수 등)를 의도된 오류 응답으로 바꾸는 것과 트랜잭션으로 묶는 것은 이식하면서 바로 해도 된다 — 코드 주석과 이 문서에 남긴다.
3. **공유 dev DB(`djherbweb` @ 211.251.239.37)에는 절대 쓰지 않는다.** 다른 사람과 CI4 앱도 쓰는 DB다. 쓰기 동작은 SQLite 메모리 DB 테스트로만 검증한다(§5). 스키마 변경·데이터 삭제는 사용자 승인 후에만.
4. 컨트롤러 하나 = 세션 하나. 끝나면 이 문서의 §7, §6을 갱신한다.

## 2. 구조와 변환 규칙

| CI4 | Laravel |
|---|---|
| `app/Config/Routes.php` | `routes/web.php` (API도 web — 세션 인증 + CSRF) |
| `App\Controllers\Api*Controller` | `App\Http\Controllers\Api\*` |
| `App\Models\Herb_m` 등 | `App\Repositories\HerbRepository` 등 (메서드 이름 그대로) |
| `BaseController` 헬퍼 | 계산 헬퍼 → `App\Http\Controllers\Controller` / 업무 로직 → `App\Services\*` (예: `OrderReturnService::CancelorReturn`) |
| `GetSessionData()` | 그대로 사용 가능 (`LoginSession`이 Laravel Auth에서 같은 배열 모양을 만든다) |
| `Check_Auth([...])` (생성자) | `->middleware('role:pharm,decoc')` — CI4에선 실제로 동작하지 않았음(§6) |
| `ResultDTO` | `App\DTOs\ResultDTO` (같은 JSON) |
| `Util_helper.php`, `Constants.php` | `app/Support/helpers.php`, `app/Support/constants.php` (이름 그대로, 전역) |
| 뷰 `app/Views/*.php` | `resources/views/*.blade.php` — 이미 148개 변환됨(`tools/convert_ci_views.php`) |

### Repository (`app/Repositories/Repository.php` 상단에 표 있음)
- 결과는 **연관배열**(전역 `PDO::FETCH_ASSOC`) → `$rows[0]['col']` 그대로. `first()`도 배열을 반환한다.
- 모든 컬럼은 **문자열**로 온다(`ATTR_STRINGIFY_FETCHES`) — CI4와 같아야 JS의 `=== '1'` 비교가 안 깨진다. `count()`는 int.
- `$this->rows($builder)` = `getResultArray()`, `$this->select($sql, ['UID'=>..])` 는 CI4식 `:UID:` 바인드를 그대로 받는다.
- `groupStart()->like()->orLike()` → `where(fn ($q) => $q->where(c,'like',"%v%")->orWhere(...))`
- 쓰기는 `$this->db()->transaction(fn () => ...)`.
- 연결은 기본값(`null`). 하드코딩 금지 — 테스트가 SQLite로 바꿀 수 있어야 한다.

### 컨트롤러 공통 (`Controller`)
- `$this->params()` = `getPost('params') ?? []` (배열 아니면 `[]`)
- `$this->requireLoginAndToken()` = NoLogin → Error001(토큰) 체크, 실패 시 응답 반환
- `$this->respond($data)` = JSON(유니코드 그대로)
- 예시: `ApiDecocController::guard()` (로그인→토큰→역할→params 순서)

### 라우트 주의: 중복 URL
CI4는 **먼저** 등록된 라우트가 이기고, Laravel은 **나중** 것이 이긴다. 같은 URL은 한 번만, CI4가 실제로 쓰던 컨트롤러로 등록한다.
- `Api/Load_Herb_Info` → `ApiCommonController` (ApiController 쪽은 등록 금지)
- `Api/Cancel_Order`, `Api/Like_Do` → `ApiController` (ApiDecocController의 같은 이름 메서드는 죽은 코드라 이식 안 함). 단 `ApiController::Cancel_Order`는 CI4에 없음 — §6-12
- `Api/Input_Pharm_Material_InOut` → CI4 라우트가 오타 메서드 `Input_Psharm_Material_InOut`를 가리킴(404). Laravel도 같은 404 유지 — §6-13

### 요청값 전처리: Laravel 방식 유지 (2026-11-23 결정)
Laravel 기본 전역 미들웨어 `TrimStrings`·`ConvertEmptyStringsToNull`을 **켜 둔다**(CI4엔 없음). POST의 `''`는 `null`, 앞뒤 공백은 잘린다. `$params['x'] ?? ''`·`empty()`·`$this->post()` 판정은 CI4와 같다.
- **받은 값을 그대로 DB에 쓰는 곳은 `$this->blank($v)`(null→`''`)·`$this->blankAll($arr)`로 감싼다** (`Controller`). 레거시 테이블은 `''`를 기대하고 NOT NULL 컬럼이 많다(단건 INSERT에 NULL이면 MySQL 1048 오류). 키가 없으면 CI4처럼 그대로 오류.
  적용: `Update_Pharm_Vendor`, `Insert_Pharm_Medicine_Product`, `Update_Decoc_Info`, 게시판 글·댓글(`BoardActions`), 배송지(`CartOrderActions`), 약재매칭(`MatchActions`). 새로 이식할 때도 같은 기준.
- 로그인 비밀번호 필드는 `passwd`라 Laravel 기본 예외(`password`)에 안 걸림 → `bootstrap/app.php`에서 `trimStrings(except: ['passwd'])`.
- 테스트: `InputNormalizationTest`, `ApiPharmWriteTest::test_vendor_insert_update_delete`.

## 3. 인증 (Laravel Auth)

- 세션 가드 + `App\Models\Member`(`V_MEMBER_INFO` 뷰) + `App\Auth\LegacyMemberProvider`(비밀번호는 MySQL `PASSWORD()`로 검증, 재해시 안 함).
- 자동 로그인 = Laravel remember-me, `herb_member.remember_token` 사용 (dev DB에 추가됨, **운영 DB는 컬럼 추가 후** `HANYACK_REMEMBER_ME=true`).
- `#token` 히든값 / `Authorization: Bearer` = 세션 CSRF 토큰. `Check_Token()`은 로그인 + 토큰 일치 확인.
- CSRF: `public/assets/laravel/csrf.js`가 jQuery·XHR·fetch·form 전송에 토큰을 자동으로 붙인다(기존 JS 수정 없음).
- CI4 로그인 쿠키와는 호환되지 않는다(전환일에 전원 재로그인).

## 4. 실행

- Livewire JS는 `public/vendor/livewire/`에 복사해 둔 파일을 쓴다 (`php artisan livewire:publish --assets`). 라우터 없이 `php -S ... -t public`으로 띄운 서버(IntelliJ "hanyack" 실행 설정 등)는 `/livewire-…/livewire.js`를 404로 돌려 Livewire 버튼이 모두 멈추기 때문. `composer update` 때 `post-update-cmd`가 다시 복사한다. Livewire 버전을 바꾸고 이 단계가 빠지면 화면 JS와 서버 버전이 어긋나니 직접 다시 실행할 것.

```bash
php D:/Workspace/hanyack-laravel/artisan serve --port=8000      # Laravel
cd D:/Workspace/hanyack && php spark serve --port 8080          # CI4 (localhost 전용, 127.0.0.1 아님)
cd D:/Workspace/hanyack-laravel && php artisan test             # 테스트 (SQLite만 사용)
```
`.env`의 dev DB 접속정보는 CI4 `.env`의 `database.Dev.*`와 같다.

## 5. 검증 방법

### 읽기 액션: CI4와 결과 비교 (parity, 읽기 전용)
같은 dev DB 데이터로 **CI4 원본 컨트롤러**와 **Laravel 라우트**를 각각 실행해 JSON을 값·타입까지 비교한다. 실제 계정 정보는 필요 없다(가짜 사용자, CI4 쪽은 `Check_Token`만 우회).

```powershell
powershell -ExecutionPolicy Bypass -File tools\parity\run.ps1 -Cases tools\parity\cases_decoc.php
```
- 새 컨트롤러: `tools/parity/cases_decoc.php`를 복사해 `cases_pharm.php` 등을 만든다. **읽기 엔드포인트만**, `read_only_endpoints`에 나열(양쪽 하네스가 그 외는 거부).
- `params` 대신 옛 방식(`getPost('sn')`)이면 `raw_post`, CI4 메서드명이 URL과 다르면 `method`.
- `shuffle()`하는 목록은 `shuffled_lists`에 경로를 넣는다.
- 결과 0건인 케이스는 의미가 약하다 — 실제로 행이 나오는 값을 고른다.
- 공개 API(로그인 불필요)는 두 서버를 띄워 HTTP로 비교해도 된다.

### 화면(HTML): CI4와 렌더링 결과 비교 (읽기 전용)
```powershell
powershell -ExecutionPolicy Bypass -File tools\parity\run_screens.ps1 -Cases tools\parity\screen_cases_pharm.php [-Dump]
```
- `screen_cases_{pharm,decoc,master,board,common_ctl}.php`. 각 케이스 `{as, url, ci4: 'Controller::method', get}`. CI4 쪽은 원본 메서드를 직접 호출하고 `gatherOutput()`처럼 본문을 만든다(문자열/Response 본문, null → `''`, 리다이렉트 → 경로, 메서드 없음 → 404).
- 정규화(`compare_screens.php`): Laravel CSRF 줄, `rnd=`, `#token` 값, 호스트, CI4 `DEBUG-VIEW` 주석, 공백. 의도된 차이는 케이스에 `expect_diff`(사유)를 단다. `-Dump`는 다른 케이스의 정규화 HTML을 `diff_*.html`로 남긴다(gitignore).

### 쓰기 액션: SQLite 테스트
`tests/Feature/ApiDecocWriteTest.php` 방식 — `setUp()`에서 필요한 테이블/뷰만 `Schema::create`로 만든다.
- `phpunit.xml`이 MySQL 호스트를 막고, `Tests\TestCase`가 실제 호스트를 감지하면 테스트를 시작하지 않는다. **이 가드를 끄지 말 것.** (2026-11-20, 연결 하드코딩 때문에 테스트가 dev DB에 4행을 쓴 사고가 있었음 — 정리 완료)
- 테스트에서는 CSRF 검사가 꺼진다(Laravel 기본). CSRF는 실제 HTTP로 확인.

## 6. CI4 원본에서 발견한 문제 (수정 예정 — 사용자가 전부 고치기로 함)

| # | 위치 | 문제 | 상태 |
|---|---|---|---|
| 1 | `ApiDecoc::Delete_Decoc_Order` → `CancelorReturn` | `ORDER_CANCEL`='6'을 넘겨서 **주문취소가 전체반품(rtyp 2)으로 기록**됨. 또 취소 분기(process 5)는 반품 금액에 **단가만** 기록(반품은 수량×단가) | **수정(2026-11-23)**: `OrderReturnService::PROCESS_CANCEL`(5) 사용 → rtyp 1, 금액 = 수량×단가. 테스트 `test_delete_order_records_a_cancel` |
| 2 | `Order_m::Cnt_Order_Decoc_All`, `Distinct_Order_Decoc` | 날짜 없을 때 목록은 `od_status<3`(전체 기간), 총건수·상품명 검색은 **오늘 주문만** → 목록 10건/totalRs 0, 이름 검색은 오늘 것만 | **수정**: 총건수도 목록과 같은 조건, 이름 검색은 날짜 없으면 기간 제한 없음(목록의 status 조건이 거름). parity #12는 의도된 DIFF(CI4 0 → 11) |
| 3 | `ApiDecoc::Update_Decoc_Info` | 클라이언트가 보낸 컬럼을 **화이트리스트 없이** 업데이트, 소유(cfcode) 확인 없음 | **수정**: `optimal_stock`, `is_manage`만(nsmartOrder_Do.js가 보내는 전부). decoc은 자기 cfcode 행만(남의 sn → ecnt 0), master는 전체 |
| 4 | ApiDecoc 재고·매칭 API 전반 (+ `Delete_Decoc_Order`) | `cfcode`를 세션이 아닌 **파라미터**에서 받음 → 탕전실 계정이 다른 탕전실 데이터 조회·수정 가능. 주문취소도 소유 확인 없음 | **수정**: `scopedCfcode()` — decoc은 항상 세션 `mi_cf`(보낸 cfcode 무시), master만 지정 가능(없으면 세션값). 주문취소는 남의 주문이면 Error005. 화면 JS는 원래 세션 cfcode를 보내므로 영향 없음 |
| 12 | `Routes.php` `Api/Cancel_Order` → `ApiController::Cancel_Order` | **ApiController에 그 메서드가 없음** → CI4에서도 404. (ApiDecocController의 같은 이름 메서드는 라우트가 안 걸린 죽은 코드) | ApiController 이식 때 JS 호출처 확인 후 결정. 반품/교환은 `Return_Do`(process를 클라이언트가 5/6/8로 보냄)라 §6-1과 무관 |
| 5 | `BaseController::Check_Auth` | 생성자에서 응답을 반환하지 않아 **역할 체크가 실제로 동작 안 함** | Laravel에서 화면은 강제, API는 `HANYACK_ENFORCE_API_ROLES=false`(경고 로그만). 로그 확인 후 true |
| 6 | `ApiShop::Load_Shop_Medicine`, `customer_header_View` | `MAIN_COM_CODE` 상수가 **어디에도 정의 안 됨** → 항상 500 | `.env` `MAIN_COM_CODE`로 설정 가능, 값 미정(사용자에게 확인) |
| 7 | `ApiCommon::Load_Herb_Info` | 외부 API 호스트가 운영(`api.djmedi.net`)으로 하드코딩 | 그대로 둠 |
| 8 | `Member_m` 로그인 | MySQL `PASSWORD()` — MySQL 8에서 제거됨 | DB 업그레이드 시 문제 |
| 9 | `burkOrder_Do.js`, `burkOrderForm_Do.js` | 옛 방식 호출(params/토큰 없음) → CI4에서도 이미 실패 | 그대로 둠 |
| 10 | `board_InqForm_View` | 맨 앞 오타 `A` | Blade 변환 시 제거함 |
| 11 | 비밀값 하드코딩 (`SECURITY_KEY`, `APIKEY`, DB 비번) | CI4 `Constants.php`/`.env` | Laravel은 `.env`로 이동. `SECURITY_KEY`는 더 이상 안 씀 |
| 13 | `Routes.php` `Api/Input_Pharm_Material_InOut` → `ApiPharmController::Input_Psharm_Material_InOut` | **메서드명 오타** → CI4에서 404. `materialList_Do.js`·`prodList_Do.js`가 호출하므로 **부자재 입출고가 동작한 적 없음** | 1:1로 404 유지(`Input_Psharm_Material_InOut()` = `abort(404)`). 실제 액션 `Input_Pharm_Material_InOut`은 이식·테스트 완료 → 고칠 땐 라우트만 바꾸면 됨 |
| 14 | `ApiPharm::Load_Pharm_VendorForSearch` | `skey`·`ve_code`가 둘 다 없으면 조회만 하고 **return 없음** → 빈 200 응답(JS JSON 파싱 실패). `prodList_Do.js`가 `{skey}`만 보냄 | 그대로(빈 body). parity #15 동일 |
| 15 | `ApiPharm::Update_Pharm_Vendor`, `Pharm_m::Update_Pharm_Vendor_Info` | 걸러낸 `$datas`가 아니라 **raw `$params`로 UPDATE**(아무 컬럼이나, `ve_isdel=1`도 가능). `Update_Pharm_Vendor_Info`는 `$micode`를 **무시**(ve_code만) → 다른 약업사 거래처 수정·삭제 가능(`Delete_Pharm_Vendor`도). `Error004` 분기는 도달 불가 | 그대로. 테스트 `test_vendor_insert_update_delete`가 현재 동작을 고정 |
| 16 | ApiPharm 소유 확인 누락 | `Load_Pharm_PackageDetail`, `Update_Pharm_Delivery_Info`(pcode), `Load_Pharm_Medicine_Info/Product/Product_Price`(hncode/hpcode)에 mi_code 확인 없음. `Update_Pharm_OrderByStep`은 `Cnt_Order_Step_Check`가 남의 sn이면 0 → 통과 → `Load_Order_Goods`(소유 필터 없음)로 **남의 주문을 내 배송묶음에 넣고 상태 변경** 가능 | 그대로 |
| 17 | `ApiPharm::Load_Pharm_Material_Log` | `skey`를 `$params['$searchkey']`(문자 그대로)에서 읽고, 모델은 `=== 2`/`=== 3`(int 엄격비교) → **입고/출고 필터가 절대 동작 안 함** | 그대로 |
| 18 | (Laravel) 전역 `TrimStrings`·`ConvertEmptyStringsToNull` | CI4와 달리 `''`→`null`, 공백 trim (§2 주의). 받은 값을 그대로 저장하는 곳에서 `NULL` 저장 | **결정(2026-11-23): Laravel 방식 유지** — 미들웨어는 켜 두고 그대로 저장하는 곳만 `blank()`/`blankAll()`로 `''` 보정, `passwd`는 trim 예외 (§2) |
| 19 | `ApiPharm::Search_Medicine_Pharm`(`skey`), `Load_Pharm_MedicineLog`(`prdcode`), `Insert_Pharm_Medicine_Product`(가격·배치 필드) | 기본값 없이 `$params['키']` → 키가 없으면 PHP 경고 → 500 | 그대로(양쪽 다 500) |
| 20 | `ApiDjmedi::syncMedicineWeek/Month` | 새 약재 행을 INSERT할 때 `stock = mediqty`로 고정(복붙) → 주간/월간 사용량이 **재고(stock)에 저장**되고 `stock_week`/`stock_month`는 다음 실행까지 비어 있음. 또 `API_DJMEDI`가 dev/prod 모두 `api.djmedi.Live` → dev 서버에서도 **운영 API** 호출 | 그대로. 테스트 `test_week_and_month_update_their_column_but_new_rows_get_stock`이 고정. 호스트는 `.env` `DJMEDI_API_LIVE_URL`(기본 운영) |
| 21 | `ApiDjmedi` 3개 액션 | 인증 없이 `?tk=` 토큰 하나로 보호(생성자 Check_Auth 주석 처리), 토큰이 URL(로그·리퍼러)에 노출. 같은 코드 3벌 복붙 | 그대로(Laravel은 `sync()` 하나로 합침, 동작 동일). CSRF는 이 3개 URL만 예외(`bootstrap/app.php`, CI4엔 CSRF 없음) |
| 22 | `Routes.php` ApiController 라우트 7개 | 메서드가 없음 → CI4에서 404: `Cancel_Order`(호출처 없음), `Load_herbList`(herbListMaster_Do.js·deliveryListPharm_Do.js가 호출 → **그 화면 목록이 동작 안 함**), `Update_Delicode`(shipListPharm_Do.js → 송장번호 수정 안 됨), `Order_Step_Do`, `Load_Cart_Count`, `Load_DecocHerbList`, `Update_Edited_RContent` | 404 유지(`ApiController::notFound`, 역할 미들웨어 밖). 테스트 `test_routes_without_a_ci4_method_are_404` |
| 23 | dev DB 뷰 `v_order_goods_return` | 깨진 뷰(1356: 없는 테이블/컬럼 참조) → `Load_Claim_Info`(반품/교환 목록 3개 화면)가 dev에서 항상 500 | 그대로(코드는 1:1). parity 불가 → SQLite 테스트만. 운영 DB 뷰 확인 필요 |
| 24 | `Api::Return_Do` | `CancelorReturn()`에 `cfcode`를 안 넘김 → 정의 안 된 키 경고 → **djmedi API로 재고 반품을 보낸 뒤** 500, 반품 기록·주문 수정은 안 됨(외부 재고와 불일치). 소유 확인도 없음 | 같은 지점에서 500 대신 `error`/'반품처리에 실패 하였습니다.'(§1-2). 고칠 땐 `'cfcode' => $user['mi_cf']`를 넣고 `$this->returns->CancelorReturn()` 호출. 테스트 `test_return_do_calls_the_api_but_records_nothing_like_ci4` |
| 25 | `Api::Like_Do` | INSERT에 없는 컬럼 `mi_code`(테이블은 `cfcode`), DELETE는 정의 안 된 `$param['cfcode']` → **항상 500**. mainList_Do.js가 호출 | 1:1(500). 정상 동작하는 건 ApiDecoc `Process_Herb_Like` |
| 26 | `Api::Insert_Cart` | 없는 메서드 `Herb_m::Load_Cart_Info`·`Insert_Cart2` 호출 → 존재하는 상품이 하나라도 있으면 500(쓰기 전). mainList_Do.js가 호출 | 같은 조건에서 `error`/'장바구니 담기에 실패하였습니다.'(§1-2). 동작하는 장바구니는 ApiDecoc `Add_Decoc_Cart` |
| 27 | `Api::Delete_DeliInfo` | 응답에 `$param`·`$echo`(디버그 `ehoc`,`ehoc2`)를 넣는데, 주소 행을 찾기 전 분기(NoLogin·권한·빈 POST·없는 sn)에서는 정의되지 않음 → 500 | 결과 코드 + 해당 키 `null`(§1-2). 배송지 API 4개는 **decoc 전용**인데 pharm 화면 JS(deliInfo_Do.js, memberList_Do.js, setPrice_Do.js)도 호출 → type101/111. 주소가 하나도 없으면 `Insert_DeliInfo`가 type108(첫 주소 등록 불가) |
| 28 | dev DB 뷰 `v_order_goods_info` vs ApiController 옛 코드 | 뷰에 `sn`, `od_wcode`, `fk_hncode`, `mm_medicine`, `memaker`, `n_key`, `hn_number`, `hn_sellEDate`가 **없음** → `Load_OrderList`(ORDER BY sn) 항상 500, `Return_Do`·`Incoming_Do`는 `$Rs[0]['fk_hncode']` 등에서 500. 뷰가 ApiPharm/Decoc용으로 바뀌고 ApiController는 안 따라간 것으로 보임 | 코드는 1:1(Laravel도 같은 지점에서 500). SQLite 테스트는 CI4 코드가 기대하는 컬럼으로 동작을 고정. 운영 DB 뷰 정의 확인 필요 |
| 29 | `Api::Ship_Step`, `Api::Insert_Package_Deli_Data` | `Ship_Step`: `Load_Package_Goods_Active(['w_code','p_type'])`인데 모델은 `mi_code`·`cfcode`를 읽음 → 첫 행에서 500(쓰기 전). `Insert_Package_Deli_Data`: 마지막에 없는 `Order_m::Update_Deli_info` 호출 → **주문 상태·송장번호를 바꾸고 로그까지 남긴 뒤** 500(포장 상태는 안 바뀜). dev에선 그 전에 `oSN`·`sn` 컬럼이 없어서 500 | 둘 다 같은 지점에서 `error` 응답, **아무것도 안 씀**(§1-2 + 트랜잭션 롤백과 같음). ApiPharm `Update_Pharm_OrderByStep`/`Update_Pharm_Delivery_Info`가 실제로 쓰이는 대체 기능 |
| 30 | dev DB에 **`v_product_info_all` 뷰가 없음** | `Herb_m::Load_Product_Code/Sn`, `Load_Product_Match1`, `Load_Product_mdMedi2` 등을 쓰는 ApiController 액션(매칭·상품 승인·장바구니 등)이 dev에서 항상 500. 또 `Match_Proc`은 `herb_product_match`에 없는 컬럼(`hd_code`,`mm_title_kor`,`mm_origin_kor`), `herb_product`에 없는 `fk_mmsn`을 써서 양쪽 분기 모두 500 | 1:1. 운영 DB에 뷰가 있는지 확인 필요(없으면 화면 다수가 죽은 기능) |
| 31 | `Api::Load_herb_Decoc` 등 | 비로그인 시 `$info`만 정하고 `$data`를 반환 → 500. `Load_Decoc_Herb_List`·`Load_Decoc_Match_Info2`는 API resultCode≠200이면 `$result` 미정의 → 500 | NoLogin / type103 응답(§1-2) |
| 32 | `Api::Load_SmartOrderHerb`, 재고 병합(`Load_Sale_Herb`·`Load_PharmHerbList`) | `Load_SmartOrderHerb`는 없는 `Herb_m::Load_Product_Matched` 호출 → djmedi 목록에 항목이 있으면 500(호출 JS 없음). 재고 병합은 API가 모르는 코드를 주면 `array_search`=false → **0번 행에 재고를 덮어씀**. `Load_Sale_Herb`의 `hn_like`는 cfcode 자리에 mi_code를 넘겨 항상 0 | `Load_SmartOrderHerb`는 `error` 응답(§1-2), 나머지 1:1 |
| 34 | 화면 컨트롤러 공통 | ① `fn_Alert()`/`fn_AlertClose()` 뒤 `return ''`/`return;`/return 없음 → CI4 `gatherOutput()`이 본문을 (빈) 컨트롤러 출력으로 덮어써서 **알림이 뜨지 않고 빈 화면**(잘못된 `cd`/`hd`, 없는 주문·약재, 남의 바코드 등 거의 모든 거절 분기). 같은 이유로 생성자 `Check_Auth`도 무효(§6-5). ② 라우트는 있는데 **메서드가 없음** → 404: `Mypharm/prodLog`, `Mydecoc/cancelOrder`, `Mydecoc/claim/exchange`, `Board/board_InqForm`, `Board/burkOrder`. ③ 모바일 UA면 `mobile/pharm/*` 뷰(11개)가 CI4에도 없어 500 | 1:1(빈 본문 `''`, 404는 라우트 미등록). 고칠 땐 `return fn_Alert(...)`로 바꾸면 됨 |
| 35 | `HerbPharm::herbReg_Do`, `Herb_Edit_Do` | 로그인 확인 없음, 등록자/수정자를 **POST `p_uid`**에서 받음(수정은 그 uid의 업체 = 상품 업체인지만 확인 → uid만 알면 남의 상품 수정). `herbReg_Do`: `hn_code`를 `Make_Code(1)`(**'PA' 접두사**, 상품은 원래 HB=7)로 만들고, 체크박스 `unuse`가 없으면(해제) **상품·가격을 INSERT한 뒤** 500. `Update_Product_isSell`은 **뷰** `v_product_info_all`을 UPDATE(dev에 없음). `Herb_Edit_Do`: type111/102/103 분기에서 미정의 `$code` → 500 | 보안·코드는 1:1. 쓰기는 트랜잭션으로 묶어 `unuse` 없음 500이면 **아무것도 안 남음**(§1-2), 오류 분기는 결과 코드 + `info: ''`. 호출 JS는 `burkOrder_Do.js`(§6-9로 이미 실패), `herb_Edit_Do.js` |
| 36 | `HerbDecoc::claim` (`Mydecoc/return?gd=`) | 주문 소유 확인 없음. 배송완료 전(`gd_delicomplete` NULL)이면 `fn_toDaysDiffUp(null)` TypeError → 500(의도는 "배송완료 중인 주문만" 알림). dev에선 `v_order_goods_info`에 `mm_medicine`이 없어 통과해도 500(§6-28) | 1:1. parity 동일(양쪽 500) |
| 37 | `BoardController` | 비로그인 → 알림 무효 후 미정의 `$uid` 500(Laravel은 미들웨어가 로그인으로 보냄 — parity 의도된 차이). `bList` bid 1~3 외 + 게시판 설정 있음 → 미정의 `$view_name` 500, 설정 없음 → 본문이 `fn_Console_log` 스크립트뿐. `editForm/replyForm/InqForm`은 글·댓글이 없으면 `[0]` 500. **`boardForm_Do`는 정의 안 된 전역 `NOW()` 호출 → POST가 있으면 항상 500**(쓰기 전) | 500·빈 화면은 1:1. `boardForm_Do`는 type102 응답(아무것도 안 씀, §1-2). 실제 글쓰기는 `Api/Insert_BContent` |
| 33 | 게시판 API(`Board_m`) | 로그인 확인 없음(비로그인 시 세션 user `''`에서 오프셋 읽기 → 500). `Insert_BContent`는 작성자 uid를 **POST `p_uid`**에서, 수정·삭제는 **POST `b_uid` == 세션 uid**만 확인(글 주인 확인 아님) → 누구나 남의 글 수정·삭제 가능. 빈 POST면 응답 없음(빈 200). `Upload_Board_AttachedImg`는 `if ($file <= 0)` 때문에 항상 500. `Upload/Update_Board_Attachment`는 key가 attachedImg/files가 아니면 파일 저장 후 `$path2` 미정의 500. `del_Reply`는 비마스터·JSON 본문이면 500. `Board_m::Del_Attachment`는 트랜잭션을 열고 닫지 않음 | 보안 문제는 1:1. `Upload_Board_AttachedImg` → Error104 응답, 다른 key → type105(파일 저장 전) (§1-2). `del_Reply` 500은 유지 |

## 7. 진행 상황

### 완료
- [x] 기반: 설정, DB(MySQL lax mode, utf8mb4_general_ci), 헬퍼·상수, 뷰 148개 Blade 변환, CSRF 브리지
- [x] 인증: Laravel Auth + remember-me, 역할 미들웨어
- [x] `MemberController` (Login, Join, Login_Do, LogOut), `MainController::Main`
- [x] `ApiCommonController` (4) — 공개 API HTTP 비교 7/7 동일
- [x] `ApiShopController` (1)
- [x] `ApiDecocController` (13) — parity 18/18 동일(수정 전), 쓰기 SQLite 테스트
- [x] §6의 1~4번 수정 (2026-11-23) — parity 17/18 (#12만 의도된 DIFF), SQLite 테스트 13개
- [x] `ApiPharmController` (31 라우트, 2026-11-23) — `role:master,pharm,decoc`(CI4 생성자 Check_Auth), 액션별 역할은 CI4대로(대부분 master|pharm, `Search_Medicine_Pharm`·`Load_Pharm_Order`는 +decoc). parity `cases_pharm.php` **31/31 동일**(읽기 17개 엔드포인트 + Error002/3/4). 쓰기는 `tests/Feature/ApiPharmWriteTest.php` 13개(파일 업로드·`View_Pharm_Image` 포함). 여러 단계 쓰기는 트랜잭션으로 묶음. 새 버그 §6-13~19
  - `getUnitInfo`, `OrderStepName` → `Controller`로 이동
  - parity 하네스: CI4 액션이 아무것도 반환 안 하면 `null`로 기록하도록 `Ci4ParityTest` 보완
  - `Log_Reg`(LogRepository, 연결 `djmedi4`)는 테스트에서 SQLite 기본 연결로 바꿔 끼움(테스트 안에서만)
- [x] `ApiDjmediController` (3 라우트 `Api/syncMedicine{Data,Week,Month}`, 2026-11-23) — 크론용, 미들웨어 없음(CI4 Check_Auth 주석), `?tk=`(`DJMEDI_API_TOKEN`)만 검사. 외부 API는 `fn_CURL`(Http 파사드, `Cfauthkey`), 호스트는 `hanyack.djmedi.live_url`. 읽기 액션이 없어 parity 없음 — **실제 실행 안 함**, `tests/Feature/ApiDjmediSyncTest.php` 5개(`Http::fake` + `preventStrayRequests`, SQLite). CSRF 예외는 실제 HTTP 커널로 확인(sync 200 / 다른 API 419)
  - CI4와 다른 점(§1-2, 500→오류 응답): API 연결 실패·HTTP 4xx/5xx → `Error103`, 응답에 `list`/`resultMessage` 없으면 빈 값, 토큰 설정이 비어 있으면 항상 거부
- [x] `ApiController` (59 라우트, 2026-11-23) — 아래 "남은 작업 4" 참고
- [x] 요청값 전처리 Laravel 방식 확정, 그대로 저장하는 곳 `''` 보정 (§2, §6-18, 2026-11-23)
- [x] 화면 컨트롤러 6개 (70 라우트, 2026-11-23) — 아래 "남은 작업 5" 참고
- 테스트: `php artisan test` 88개 통과

### 남은 작업 (권장 순서)
1. [x] ~~§6의 1~4번 수정~~
2. [x] ~~`ApiPharmController` + `Pharm_m`~~
3. [x] ~~`ApiDjmediController`~~
4. [x] `ApiController` (~4,000줄, 라우트 60개) — 도메인별로 나눠 여러 세션에. `Api/Load_Herb_Info` 등록 금지(§2). `Board_m` 포함
   - **옛 방식**: 거의 모든 액션이 `params`가 아니라 `getPost('sn')` 같은 낱개 POST(parity는 `raw_post`), 토큰 체크 없음(로그인만).
   - **CI4에서도 404인 라우트 7개**(메서드 없음, PHP 메서드명은 대소문자 무시라 `Load_orderList`·`Update_Product_isOk`는 정상): `Load_herbList`(herbListMaster_Do.js, deliveryListPharm_Do.js 호출), `Update_Delicode`(shipListPharm_Do.js), `Order_Step_Do`(JS 함수명일 뿐 URL 호출 없음), `Load_Cart_Count`, `Cancel_Order`(호출처 없음, §6-12), `Load_DecocHerbList`, `Update_Edited_RContent` → Laravel도 `abort(404)` 유지(§6-22)
   - 묶음(진행 순서):
     - [x] B 반품·찜: `Load_Claim_Info`, `Return_Do`, `Like_Do`, (`Cancel_Order` 404) — `Legacy\ClaimActions`, 테스트 `ApiControllerTest` 5개. parity 불가(§6-23 뷰 깨짐, 나머지는 쓰기)
     - [x] C 장바구니·주문·배송지: `Insert_Cart`, `Insert_BigOrder`, `Load_OrderList`(+`Load_orderList`), `Load_DelInfo`, `Insert_DeliInfo`, `Update_DeliInfo`, `Delete_DeliInfo`, (`Order_Step_Do`·`Load_Cart_Count` 404) — `Legacy\CartOrderActions`. parity `cases_api_c.php` **7/7**(Load_OrderList 3건은 양쪽 500, §6-28). SQLite 테스트 4개. 주문+상품·기본배송지 변경은 트랜잭션으로 묶음
   - parity 하네스 보완(2026-11-23): 양쪽 모두 500이면 `{"__status":500}`로 기록해 비교(CI4 예외 catch / Laravel 응답 코드), 원인 메시지는 STDERR
     - [x] D 탕전실 출고·배송·입고: `Load_Order_Pharm`, `Ship_Step`, `Load_Package_Decoc`, `Load_Package_Decoc_List`, `Insert_Package_Deli_Data`, `Incoming_Do`, `Load_DecocTotalStock`, (`Update_Delicode` 404) — `Legacy\ShippingActions`. parity `cases_api_d.php` **8/8**(3건 양쪽 500). SQLite/Http::fake 테스트 4개. 외부 API 호출 2개·쓰기 2개는 parity 제외
     - [x] E 약재 매칭: `Load_OrginHerb`, `Load_Match_Data`, `Match_Proc`, `Load_herb_Decoc`, `Load_Decoc_Herb_List`, `Load_Decoc_Match_Info`(2), `Insert_Match_Data`(2), `Del_Match_Data`(2) — `Legacy\MatchActions`. parity `cases_api_e.php` **11/11**(외부 API에 닿지 않는 경로만, 2건 양쪽 500). SQLite/Http::fake 테스트 4개. djmedi GET 실패(연결·HTTP 오류)는 CI4 500 → 빈 응답 취급(§1-2), 응답 코드가 200이 아닐 때 CI4가 500 나던 2곳은 type103
     - [x] F 상품 승인·판매·이벤트·업로드: `Load_Product_Info`, `Load_Medicine2`, `Update_Product_isOk`/`IsOk`, `Update_Product_Reject`, `Re_Approval`, `Update_Product_isSale`, `Insert_Product_Event`, `Load_ProductEvent`, `Upload_file`, `Upload_file_editor` — `Legacy\ProductActions`, `Controller::LoadPrice`·`Product_FileInfo` 추가. parity `cases_api_f.php` **7/7**(3건 양쪽 500 — dev에 `herb_product_event` 테이블도 없음). SQLite 테스트 4개(업로드는 `public/assets/...`에 실제로 쓰고 지움). 반려(상태+사유)는 트랜잭션. `Upload_file`·`Upload_file_editor`·`Load_Product_Info`·`Load_Medicine2`는 CI4처럼 **로그인 확인 없음**
     - [x] G 스마트오더: `Load_SmartOrderHerb`, `Load_PharmHerbList`, `Load_Sale_Herb`, (`Load_DecocHerbList`·`Load_herbList` 404) — `Legacy\SmartOrderActions`. parity `cases_api_g.php` **7/7**(3건 양쪽 500). SQLite/Http::fake 테스트 3개. `Load_PharmHerbList`만 새 방식(params+토큰, 토큰 실패 코드는 CI4대로 **Error003**)
     - [x] A 게시판(`Board_m`): `Load_Board_List`, `Upload_Board_AttachedImg`, `Upload_Board_Attachment`, `Update_Board_Attachment`, `Insert_BContent`, `Update_Edited_BContent`, `Insert_RContent`, `Del_bContent_Data`, `del_Reply`, (`Update_Edited_RContent` 404) — `Legacy\BoardActions` + `BoardRepository`(Board_m 전체). parity `cases_api_a.php` **7/7**(실제 행·댓글·첨부 포함). SQLite 테스트 2개
   - **완료(2026-11-23)**: Laravel 라우트 59개(60 − `Load_Herb_Info`) = 액션 52 + 404 7. parity 합계 54/54 동일(A 7, C 7, D 8, E 11, F 7, G 7, B 없음 — 같은 컬럼이 없어 양쪽 500인 경우 포함). `tests/Feature/ApiControllerTest.php` 26개, 전체 `php artisan test` **77개 통과**
   - 구조: `Api\ApiController`(공통 헬퍼 `out()`·`sessionUser()`·`djherb()`, `notFound()`) + 트레이트 `Api\Legacy\{Claim,CartOrder,Shipping,Match,Product,SmartOrder,Board}Actions`
   - **dev DB에서는 ApiController 대부분이 CI4에서도 동작하지 않음**(§6-28·30: `v_order_goods_info` 컬럼 차이, `v_product_info_all`·`herb_product_event` 없음). 정상 동작 확인된 건 게시판·배송지 조회 정도 → 운영 DB 스키마 확인이 먼저
   - 미결정: `Api/Cancel_Order`(호출 JS 없음, CI4 404) — 현재 404 유지, 사용자 결정 대기
5. [x] 화면 컨트롤러 (2026-11-23) — 순서: HerbPharm → HerbDecoc(+`pop/popMaching`, `Mydecoc/SmartOrder`=OrderController) → Herb → Board → Order(`Order/Cart`) → Common(`Product/*`)
   - CI4 라우트: Mypharm 33(+`/`), Mydecoc 16 + pop 1, Mypage 13, Board 8, `Order/Cart` 1, `Product/*` 3. `Product/PList`는 CI4에서 주석 처리(이식 안 함)
   - **CI4에서도 404**(메서드 없음, Laravel은 라우트 미등록): `Mypharm/prodLog`, `Mydecoc/cancelOrder`, `Mydecoc/claim/exchange`, `Board/board_InqForm`, `Board/burkOrder` (§6-34)
   - 검증: 화면 HTML parity 하네스 `tools/parity/run_screens.ps1 -Cases tools/parity/screen_cases_*.php [-Dump]` (CI4 원본 메서드 vs Laravel 라우트, 같은 dev DB, GET만, 가짜 사용자). 정규화: CSRF 줄·`rnd=`·`#token` 값·호스트·CI4 DEBUG-VIEW 주석·공백. 쓰기는 SQLite(`tests/Concerns/ScreenTables` = 헤더용 `V_CART_INFO`)
   - 공통 헬퍼(`Controller`): `mainData()`(CI4 `$main_data` — 그 액션이 쓰던 키만), `loginRedirect()`, `get()`, `LoadAddress()`, `Order_Type_Name()`
   - [x] `HerbPharmController` (32 라우트) — `role:master,pharm`. parity `screen_cases_pharm.php` **41/41 동일**(dev에 `v_product_info_all` 없어 3건 양쪽 500). `tests/Feature/HerbPharmScreenTest.php` 4개(역할·렌더·`herbReg_Do`·`Herb_Edit_Do`). 모바일 분기는 CI4에도 뷰 없음(§6-34)
   - [x] `HerbDecocController` (14 라우트 + `pop/popMaching`) + `OrderController` (`Order/Cart`, `Mydecoc/SmartOrder`) — `role:master,decoc`. parity `screen_cases_decoc.php` **23/23**(404 2건, `return` 실제 행은 양쪽 500 §6-36)
   - [x] `HerbController` (13 라우트) — `role:master`. parity `screen_cases_master.php` **14/14**. `LoadDecoc`/`LoadDecocOption`/`LoadNationOption` → `Controller`, `Herb_m::Load_Decoc_List` 추가
   - [x] `BoardController` (6 라우트) — `role:master,pharm,decoc`. parity `screen_cases_board.php` **16/16**(비로그인 1건은 의도된 차이: CI4 500 → 로그인 이동). `boardForm_Do` §6-37
   - [x] `CommonController` (`Product/itemDetail`·`itemDetail_m`·`mainHerbList`) — 미들웨어 없음(CI4에 Check_Auth 없음, itemDetail 공개). parity `screen_cases_common_ctl.php` **11/11**
   - **완료(2026-11-23)**: 화면 라우트 70개 등록(CI4 75개 − 메서드 없는 404 5개). 화면 parity 합계 **105/105**(의도된 차이 1 포함). SQLite `HerbPharmScreenTest` 4 + `ScreenControllersTest` 6, 전체 `php artisan test` **88개 통과**
   - 미확인: 모바일 UA 분기(§7-6), 실제 로그인 후 화면 JS 동작(§7-7) — parity는 서버가 그리는 HTML까지만 비교
6. [ ] 모바일 화면(`react_container` — `/react/static`이 public에 없음, CI4에서도 확인 필요)
7. [ ] 실제 계정 로그인 후 화면별 수동 확인 (사용자)
8. [ ] 운영 전환: 운영 DB `remember_token` 컬럼, 운영 DB에 새 테이블 `herb_pharm_sales_member`(`database/sql/herb_pharm_sales_member.sql`, 약재상 영업사원 관리)·`herb_order_sales`(`database/sql/herb_order_sales.sql`, 수기주문 영업사원 기록), `.env` 운영값, `HANYACK_ENFORCE_API_ROLES` 결정, 웹서버 설정

### Repository 이식 현황
- `MemberRepository`, `LogRepository`, `ShopRepository`: 전체
- `PharmRepository` (`Pharm_m`): 전체 (미사용 `Batch_Pharm_Medicine_Price`, `Load_Pharm_Vendor` 포함)
- `HerbRepository`: Common·Decoc·Pharm·Djmedi(`Chk_Medicine_Info`, `Insert_Medicine_Info`, `Update_Medicine_Stock`)에 필요한 것만 (`Herb_m`은 ~120개 메서드)
- `OrderRepository`: Decoc + CancelorReturn + Pharm(배송묶음·주문 단계·약업사 주문목록)에 필요한 것만
- `LogRepository`: 연결이 `'djmedi4'`로 고정돼 있음(CI4 `Log_m` 그룹) — "하드코딩 금지" 규칙과 어긋나 테스트에서 매번 바꿔 끼워야 함. 정리 필요
- `BoardRepository` (`Board_m`): 전체 (2026-11-23)
- `HerbRepository`·`OrderRepository`: ApiController에 필요한 메서드 추가(매칭, 배송지, 상품 승인/이벤트/파일, 스마트오더 목록, 주문 목록/반품)
- `HerbRepository`·`OrderRepository`: 화면 컨트롤러용 추가(옵션 목록 `Load_option2/3/_nation`, 상품 등록 `Insert_Product`·`Insert_Product_price`·`Update_Product_isSell`·`Update_Product_Price_All`, `Load_Product_PrdInfo`, `Load_Medicine_infoByHpcode`, `Load_Company_Address`, `Load_Product_Match_info2`, `Load_Decoc_List` / `Load_Order_Package_ListByPacode`, `Load_Order_PackageByPcode`, `Load_Company`)
- `Main_m`: 미이식
