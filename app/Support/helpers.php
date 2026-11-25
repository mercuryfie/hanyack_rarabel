<?php

/*
 | Global helpers ported from CI4 app/Helpers/Util_helper.php.
 | Function names and return values are kept identical so controllers/views port 1:1.
 | Only framework calls changed (CI services -> Laravel facades).
 */

use Carbon\Carbon;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

function fnFormatWeight(float $grams, int $precision = 2): string
{
    if ($grams >= 1000000) {
        $value = $grams / 1000000;
        $unit = 't';
    } elseif ($grams >= 1000) {
        $value = $grams / 1000;
        $unit = 'kg';
    } else {
        $value = $grams;
        $unit = 'g';
    }

    return round($value, $precision) . $unit;
}

function Prn_Log($data)
{
    Log::info(print_r($data, true));
}

/**
 * CI4 compared the Bearer token (encrypted herb_member.token) with the DB.
 * Now: logged in via Laravel Auth AND the Bearer value equals this session's token
 * (what LoginSession puts in the hidden #token input).
 */
function Check_Token($sessinarr = null): bool
{
    if (! Auth::check() || ! request()->hasSession()) {
        return false;
    }

    $token = request()->bearerToken();
    return is_string($token) && hash_equals(request()->session()->token(), $token);
}

/** API Call (api.djmedi.net) ***/
function fn_CURL($URL, $method, $header = [], $bodyData = [])
{
    $headers = array_merge([
        'Accept' => 'application/json',
        'cache-control' => 'no-cache',
        'Cfauthkey' => APIKEY,
    ], $header);

    $request = Http::withHeaders($headers)->timeout(30);

    if (strtoupper($method) === 'GET') {
        $response = $request->get($URL, $bodyData ?: null);
    } else {
        $response = $request->asForm()->send(strtoupper($method), $URL, ['form_params' => $bodyData]);
    }

    // CI4's CURLRequest threw on 4xx/5xx (http_errors=true by default); keep that behaviour.
    $response->throw();

    return json_decode($response->body(), true);
}

function fn_ENV_URL()
{
    return rtrim((string) config('hanyack.djmedi.url'), '/');
}

function fn_calculatePercentage($number, $total)
{
    if ($total == 0) {
        return 0; // 0으로 나누기 방지
    }
    return floor(($number / $total) * 100);
}

function fn_isDaysDiff(string $date1, string $date2, int $days)
{
    $daysDiff = abs((int) Carbon::parse($date1)->diffInDays(Carbon::parse($date2)));
    return $daysDiff === $days;
}

function fn_toDaysDiffUp(string $date, int $days)
{
    $daysDiff = abs((int) Carbon::now()->diffInDays(Carbon::parse($date)));
    return $daysDiff >= $days;
}

function fn_ArrayMutiSorting($arr, $key1, $order1, $key2, $order2)
{
    usort($arr, function ($a, $b) use ($key1, $order1, $key2, $order2) {
        if ($a[$key1] == $b[$key1]) {
            return $order2 === 'desc' ? $b[$key2] <=> $a[$key2] : $a[$key2] <=> $b[$key2];
        }
        return $order1 === 'desc' ? $b[$key1] <=> $a[$key1] : $a[$key1] <=> $b[$key1];
    });
    return $arr;
}

function fn_ArraySorting($arr, $key, $method = 'asc')
{
    usort($arr, function ($a, $b) use ($key, $method) {
        return $method === 'desc' ? $b[$key] <=> $a[$key] : $a[$key] <=> $b[$key];
    });
    return $arr;
}

function fn_AddDay($type, $addday, $start_date = '')
{
    if ($start_date == '') {
        $currentDateTime = Carbon::now();
    } elseif (! fn_IsDateFormat($start_date)) {
        return '';
    } else {
        $currentDateTime = Carbon::create($start_date);
    }

    $str_date = $currentDateTime->addDays($addday)->toDateTimeString();
    if ($type == 1) {
        return fn_Short_Date($str_date);
    } elseif ($type == 3) {
        return $currentDateTime->format('Y-m-d');
    }
    return $str_date;
}

function fn_IsDateFormat($string)
{
    return (bool) preg_match("/^([0-9]{4})-([0-9]{2})-([0-9]{2}) ([0-9]{2})\:([0-9]{2})\:([0-9]{2})$/", (string) $string);
}

function fn_IsEmpty($value)
{
    return $value == '' || $value == null || empty($value) || $value == 'null' || ! isset($value);
}

function fn_Console_log($data)
{
    echo "<script>console.log( 'PHP_Console: " . $data . "' );</script>";
}

function fn_Short_Date($date)
{
    return str_replace('-', '.', fn_String_Nomal_Left((string) $date, 10));
}

function fn_Str_File_Sise($size)
{
    if (! $size) {
        return '0';
    } elseif ($size < 1024) {
        return $size . ' Byte';
    } elseif ($size < 1024 * 1024) {
        return ($size / 1024) . ' KB';
    } elseif ($size < 1024 * 1024 * 1024) {
        return ($size / 1024 / 1024) . 'MB';
    }
    return ($size / 1024 / 1024 / 1024) . ' GB';
}

function fn_Make_Fields($fields)
{
    return $fields[0] == 'ALL' ? '*' : implode(',', $fields);
}

function fn_String_Nomal_Left($string, $count)
{
    return mb_strlen($string, 'UTF-8') > $count ? mb_substr($string, 0, $count, 'UTF-8') : $string;
}

/*** 배열 갯수 체크 ***/
function fn_ArrayCnt($array = null)
{
    if (is_array($array) || $array instanceof Countable) {
        return count($array);
    }
    return 0;
}

/*** 모바일 체크 ***/
function fn_MobileCheck()
{
    $ua = strtolower((string) request()->userAgent());
    $ary_m = ['iPhone', 'iPod', 'IPad', 'Android', 'Blackberry', "SymbianOS|SCH-M\d+", 'Opera Mini', 'Windows CE', 'Nokia', 'Sony', 'Samsung', 'LGTelecom', 'SKT', 'Mobile', 'Phone'];
    foreach ($ary_m as $pattern) {
        if (preg_match("/$pattern/i", $ua)) {
            return 1;
        }
    }
    return 0;
}

/*** 확장자 얻기 ***/
function fn_GetExtension($filename)
{
    $file = explode('.', basename($filename));
    $count = count($file);
    return $count > 1 ? strtolower($file[$count - 1]) : '';
}

function fn_ctimestamp()
{
    defined('TIMESTAMP') or define('TIMESTAMP', time());
    return TIMESTAMP;
}

/*** DATE 함수의 약간 변형 ***/
function fn_cdate($date, $timestamp = '')
{
    defined('TIMESTAMP') or define('TIMESTAMP', time());
    return $timestamp ? date($date, $timestamp) : date($date, TIMESTAMP);
}

function fn_DisplayDatetime($datetime = '', $type = '', $custom = '')
{
    if (! $datetime) {
        return false;
    }

    if ($type == 'sns') {
        $diff = fn_ctimestamp() - strtotime($datetime);
        $s = 60;
        $h = $s * 60;
        $d = $h * 24;
        $y = $d * 10;

        if ($diff < $s) {
            $result = $diff . '초전';
        } elseif ($h > $diff && $diff >= $s) {
            $result = round($diff / $s) . '분전';
        } elseif ($d > $diff && $diff >= $h) {
            $result = round($diff / $h) . '시간전';
        } elseif ($y > $diff && $diff >= $d) {
            $result = round($diff / $d) . '일전';
        } elseif (substr($datetime, 0, 10) == fn_cdate('Y-m-d')) {
            $result = str_replace('-', '.', substr($datetime, 11, 5));
        } else {
            $result = substr($datetime, 5, 5);
        }
    } elseif ($type == 'user' && $custom) {
        return fn_cdate($custom, strtotime($datetime));
    } elseif ($type == 'full') {
        if (substr($datetime, 0, 10) == fn_cdate('Y-m-d')) {
            $result = substr($datetime, 11, 5);
        } elseif (substr($datetime, 0, 4) == fn_cdate('Y')) {
            $result = substr($datetime, 5, 11);
        } else {
            $result = substr($datetime, 0, 10);
        }
    } elseif (substr($datetime, 0, 10) == fn_cdate('Y-m-d')) {
        $result = substr($datetime, 11, 5);
    } else {
        $result = substr($datetime, 5, 5);
    }

    return $result;
}

/*** 배열 키값 체크 ***/
function fn_ArrayToKeys($array = '')
{
    if (! is_array($array)) {
        return false;
    }
    return array_fill_keys($array, false);
}

/*** select option ***/
function fn_SearchOption($options = '', $selected = '')
{
    if (! $options || ! is_array($options)) {
        return false;
    }

    $result = '';
    foreach ($options as $key => $val) {
        $result .= '<option value="' . $key . '" ';
        if ($selected == $key) {
            $result .= ' selected="selected" ';
        }
        $result .= ' >' . $val . '</option>';
    }
    return $result;
}

/*** 글자자르기 ***/
function fn_CutStr($str = '', $len = '', $suffix = '…')
{
    $arr_str = preg_split('//u', $str, -1, PREG_SPLIT_NO_EMPTY);
    $str_len = count($arr_str);

    if ($str_len >= $len) {
        return implode('', array_slice($arr_str, 0, $len)) . ($str_len > $len ? $suffix : '');
    }
    return implode('', $arr_str);
}

/*** 금지어 필터 ***/
function fn_Except_FilterWord($word)
{
    foreach (explode(',', trim(FILTER_WORD)) as $val) {
        if (stripos($word, $val) !== false) {
            return $val;
        }
    }
    return '';
}

/*** ip 를 정한 형식에 따라 보여주기 ***/
function fn_DisplayIpaddress($ip = '', $type = '0001')
{
    if (strlen($type) != 4 || ! $ip) {
        return false;
    }

    $regex = ($type[0] == '1') ? '\\1' : '&#9825;';
    $regex .= '.' . (($type[1] == '1') ? '\\2' : '&#9825;');
    $regex .= '.' . (($type[2] == '1') ? '\\3' : '&#9825;');
    $regex .= '.' . (($type[3] == '1') ? '\\4' : '&#9825;');
    return preg_replace('/([0-9]+).([0-9]+).([0-9]+).([0-9]+)/', $regex, $ip);
}

/*** number 출력 모양 ***/
function fn_NumberFormatShort($n, $precision = 1)
{
    if ($n < 900) {
        $n_format = number_format($n, $precision);
        $suffix = '';
    } elseif ($n < 900000) {
        $n_format = number_format($n / 1000, $precision);
        $suffix = 'K';
    } elseif ($n < 900000000) {
        $n_format = number_format($n / 1000000, $precision);
        $suffix = 'M';
    } elseif ($n < 900000000000) {
        $n_format = number_format($n / 1000000000, $precision);
        $suffix = 'B';
    } else {
        $n_format = number_format($n / 1000000000000, $precision);
        $suffix = 'T';
    }

    if ($precision > 0) {
        $n_format = str_replace('.' . str_repeat('0', $precision), '', $n_format);
    }

    return $n_format . $suffix;
}

/*** 퍼센트 출력 ***/
function fn_Percent($range, $total, $slice)
{
    if ($total == 0) {
        $total = 1;
    }
    if ($range == 'totalPer' || $range == 'total') {
        return round(($total * $slice) / 100);
    }
    return number_format(($slice / $total) * 100, 2, '.', '');
}

/*** 나이계산 format:xxxxxxxx ***/
function fn_MakeAge($birth)
{
    $birth_year = (int) substr($birth, 0, 4);
    $birth_month = (int) substr($birth, 4, 2);
    $birth_day = (int) substr($birth, 6, 2);
    $now_year = date('Y');
    $now_month = date('m');
    $now_day = date('d');

    if ($birth_month < $now_month) {
        return $now_year - $birth_year;
    } elseif ($birth_month == $now_month) {
        return $birth_day <= $now_day ? $now_year - $birth_year : $now_year - $birth_year - 1;
    }
    return $now_year - $birth_year - 1;
}

function fn_isphone($phone)
{
    $phone = str_replace('-', '', trim($phone));
    return (bool) preg_match('/^(01[016789])([0-9]{3,4})([0-9]{4})$/', $phone);
}

/*** 핸드폰 번호 String ***/
function fn_GetPhone($phone, $hyphen = 1)
{
    if (! fn_isphone($phone)) {
        return '';
    }
    $preg = $hyphen ? '$1-$2-$3' : '$1$2$3';
    $phone = str_replace('-', '', trim($phone));
    return preg_replace('/^(01[016789])([0-9]{3,4})([0-9]{4})$/', $preg, $phone);
}

/*** 핸드폰 번호 Check ***/
function fn_PhoneChk($phone)
{
    return fn_isphone($phone);
}

/**
 * 내부 공통: 스크립트 실행용 Response 객체 생성
 */
function render_js_response(string $script): Response
{
    $html = '<!DOCTYPE html><html><head><meta charset="UTF-8"></head><body>'
        . '<script type="text/javascript">' . $script . '</script>'
        . '</body></html>';

    return response($html, 200)->header('Content-Type', 'text/html; charset=UTF-8');
}

/**
 * 알림창 출력 후 이동 또는 이전 페이지 복귀
 */
function fn_Alert(string $msg = '', string $url = ''): Response
{
    $msg = $msg ?: '잘못된 접근입니다';
    $script = 'alert(' . json_encode($msg, JSON_UNESCAPED_UNICODE) . ');';

    if (! empty($url)) {
        $targetUrl = str_starts_with($url, 'http') ? $url : url($url);
        $script .= 'location.href = ' . json_encode($targetUrl) . ';';
    } else {
        $script .= 'history.go(-1);';
    }

    return render_js_response($script);
}

/**
 * 알림창 없이 페이지 이동 또는 이전 페이지 복귀
 */
function fn_Href(string $url = ''): Response
{
    if (! empty($url)) {
        $targetUrl = str_starts_with($url, 'http') ? $url : url($url);
        $script = 'location.href = ' . json_encode($targetUrl) . ';';
    } else {
        $script = 'history.go(-1);';
    }

    return render_js_response($script);
}

/**
 * 알림창 출력 후 현재 창 닫기 (팝업용)
 */
function fn_AlertClose(string $msg = ''): Response
{
    $msg = $msg ?: '잘못된 접근입니다';
    return render_js_response('alert(' . json_encode($msg, JSON_UNESCAPED_UNICODE) . '); window.close();');
}

/**
 * cache 파일들 캐싱안되게 처리
 */
function Prn_Rand()
{
    return ENVIRONMENT == 'development' ? rand() : '';
}
