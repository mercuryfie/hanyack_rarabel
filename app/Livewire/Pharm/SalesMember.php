<?php

namespace App\Livewire\Pharm;

use App\Repositories\SalesMemberRepository;
use App\Services\LoginSession;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * 약재상 > 환경설정 > 영업사원 관리 (Mypharm/salesMember).
 *
 * Lists / registers / edits the sales reps of the logged-in pharm (herb_pharm_sales_member,
 * modeled on herb_member). No hard delete: 승인취소 sets is_use = 0 (미승인), so later sales orders
 * can still point at the rep. userid is fixed after registration.
 */
class SalesMember extends Component
{
    private const ROLES = [AUTH_MASTER, AUTH_PHARM];

    public string $skey = '';

    /** '' = 전체, '1' = 승인, '0' = 미승인 (is_use) */
    public string $useFilter = '';

    public bool $showForm = false;

    /** null = 신규 등록. Locked: the browser cannot point the form at another row. */
    #[Locked]
    public ?int $editUid = null;

    public array $form = [];

    public function mount(): void
    {
        $this->authorizeAccess();
        $this->form = self::emptyForm();
    }

    public function create(): void
    {
        $this->authorizeAccess();
        $this->editUid = null;
        $this->form = self::emptyForm();
        $this->resetValidation();
        $this->showForm = true;
    }

    public function edit(int $uid): void
    {
        $this->authorizeAccess();
        $row = $this->repo()->Find_Sales_Member($this->micode(), $uid);
        abort_if($row === null, 404);

        $this->editUid = (int) $row['uid'];
        $this->form = [
            'userid' => (string) $row['userid'],
            'passwd' => '',
            'name' => (string) $row['name'],
            'mobile' => (string) $row['mobile'],
            'email' => (string) $row['email'],
            'memo' => (string) $row['memo'],
            'is_use' => (int) $row['is_use'] === 1,
        ];
        $this->resetValidation();
        $this->showForm = true;
    }

    public function closeForm(): void
    {
        $this->showForm = false;
        $this->editUid = null;
        $this->resetValidation();
    }

    public function save(): void
    {
        $this->authorizeAccess();
        $isNew = $this->editUid === null;
        if (! $isNew) {
            abort_if($this->repo()->Find_Sales_Member($this->micode(), $this->editUid) === null, 404);
        }

        foreach (['userid', 'name', 'mobile', 'email', 'memo'] as $k) {
            $this->form[$k] = trim((string) ($this->form[$k] ?? ''));
        }

        $rules = [
            'form.passwd' => [$isNew ? 'required' : 'nullable', 'string', 'min:4', 'max:50'],
            'form.name' => ['required', 'string', 'max:50'],
            'form.mobile' => ['nullable', 'regex:/^[0-9-]{9,15}$/'],
            'form.email' => ['nullable', 'email', 'max:50'],
            'form.memo' => ['nullable', 'string', 'max:256'],
            'form.is_use' => ['boolean'],
        ];
        if ($isNew) {
            $rules['form.userid'] = ['required', 'regex:/^[A-Za-z0-9_]{4,20}$/', Rule::unique(SalesMemberRepository::TABLE, 'userid')];
        }
        $this->validate($rules, [
            'form.userid.required' => '아이디를 입력하세요.',
            'form.userid.regex' => '아이디는 영문·숫자·_ 4~20자로 입력하세요.',
            'form.userid.unique' => '이미 사용 중인 아이디입니다.',
            'form.passwd.required' => '비밀번호를 입력하세요.',
            'form.passwd.min' => '비밀번호는 4자 이상 입력하세요.',
            'form.passwd.max' => '비밀번호는 50자 이하로 입력하세요.',
            'form.name.required' => '이름을 입력하세요.',
            'form.name.max' => '이름은 50자 이하로 입력하세요.',
            'form.mobile.regex' => '연락처는 숫자와 - 로 9~15자 입력하세요.',
            'form.email.email' => '이메일 형식이 올바르지 않습니다.',
            'form.email.max' => '이메일은 50자 이하로 입력하세요.',
            'form.memo.max' => '메모는 256자 이하로 입력하세요.',
        ]);

        $data = $this->form;
        $data['is_use'] = $data['is_use'] ? 1 : 0;
        if ($isNew) {
            $this->repo()->Insert_Sales_Member($this->micode(), $data);
            $this->alert("영업사원 {$data['name']}({$data['userid']})을(를) 등록했습니다.");
        } else {
            $this->repo()->Update_Sales_Member($this->micode(), $this->editUid, $data);
            $this->alert("영업사원 {$data['name']} 정보를 수정했습니다.");
        }
        $this->closeForm();
        $this->form = self::emptyForm();
    }

    public function toggleUse(int $uid): void
    {
        $this->authorizeAccess();
        $row = $this->repo()->Find_Sales_Member($this->micode(), $uid);
        abort_if($row === null, 404);
        $use = (int) $row['is_use'] !== 1;
        $this->repo()->Set_Sales_Member_Use($this->micode(), $uid, $use);
        $this->alert($use ? "영업사원 {$row['name']}을(를) 승인했습니다." : "영업사원 {$row['name']}의 승인을 취소했습니다.");
    }

    public function render()
    {
        $this->authorizeAccess();
        return view('livewire.pharm.sales-member', [
            'list' => $this->repo()->List_Sales_Member($this->micode(), $this->skey, $this->useFilter),
        ]);
    }

    /** Result message as a browser alert(): the view listens for this event (no banner on the page). */
    private function alert(string $message): void
    {
        $this->dispatch('sales-member-alert', message: $message);
    }

    public static function emptyForm(): array
    {
        return ['userid' => '', 'passwd' => '', 'name' => '', 'mobile' => '', 'email' => '', 'memo' => '', 'is_use' => true];
    }

    private function repo(): SalesMemberRepository
    {
        return app(SalesMemberRepository::class);
    }

    private function micode(): string
    {
        return (string) app(LoginSession::class)->user()['mi_code'];
    }

    /** /livewire/update skips the route's role:master,pharm middleware: check every request. */
    private function authorizeAccess(): void
    {
        $login = app(LoginSession::class);
        abort_unless($login->isLoggedIn() && in_array($login->role(), self::ROLES, true), 403);
    }
}
