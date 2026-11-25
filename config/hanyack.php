<?php

/*
 | Settings ported from the CI4 app (app/Config/Constants.php, Boot/*.php, .env).
 | Secrets that used to be hard-coded now come from .env.
 */
return [

    // CI4 ENVIRONMENT value: 'development' or 'production'.
    // Drives fn_ENV_URL(), Prn_Rand() and anything else that branched on ENVIRONMENT.
    'environment' => env('HANYACK_ENV', env('APP_ENV') === 'production' ? 'production' : 'development'),

    // "자동 로그인" (Laravel remember-me). Needs herb_member.remember_token:
    //   ALTER TABLE herb_member ADD COLUMN remember_token VARCHAR(100) NULL;
    // (present on the dev DB since 2026-11-20; check the live DB before enabling there).
    // While false, the checkbox is ignored and login lasts for the session (SESSION_LIFETIME).
    'remember_me' => (bool) env('HANYACK_REMEMBER_ME', false),

    // 'Cfauthkey' header sent to api.djmedi.net (CI4 APIKEY).
    'api_key' => env('DJMEDI_API_KEY'),

    // MAIN_COM_CODE: shop company code (mi_code) used by Load_Shop_Medicine / customer header.
    // CI4 referenced this constant but never defined it (the endpoint always failed with 500).
    // Empty = the endpoint answers Error003 '잘못된 접근입니다.'.
    'shop_code' => env('MAIN_COM_CODE', ''),

    'djmedi' => [
        'url' => env('DJMEDI_API_URL', 'https://devapi.djmedi.net'),
        // CI4 api.djmedi.Token: ?tk= value the cron sync endpoints (ApiDjmediController) require.
        'token' => env('DJMEDI_API_TOKEN'),
        // CI4 API_DJMEDI = getenv('api.djmedi.Live') in BOTH development and production
        // (Boot/*.php), i.e. the sync endpoints always call the live API. Used only by
        // ApiDjmediController; fn_ENV_URL() keeps using 'url' above.
        'live_url' => env('DJMEDI_API_LIVE_URL', 'https://api.djmedi.net'),
    ],

    // CI4 never actually enforced roles on Api/* calls (Check_Auth skipped AJAX requests).
    // false = log a warning on role mismatch but let the request through (same as CI4).
    // Flip to true once the logs show no legitimate cross-role calls.
    'enforce_api_roles' => (bool) env('HANYACK_ENFORCE_API_ROLES', false),
];
