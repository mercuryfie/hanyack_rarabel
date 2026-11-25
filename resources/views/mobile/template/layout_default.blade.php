<!DOCTYPE html>
<html lang="en">
<head>
    @include('mobile.include.meta_View')
    <!--CSS section-->
    <!--    <link rel="stylesheet" href="/assets/web/css/style.css?rnd=--><?php //=rand();?><!--">-->
    <link rel="stylesheet" href="/assets/web/css/styleM.css?rnd=<?= rand(); ?>">
    <!--JS section-->
    @include('mobile.include.script_View')
    <!--###############-->
</head>
<body>
@include('web.include.header_topGnb_View')
@include('mobile.include.global_View')

<main>
    @yield('content')
</main>
@include('mobile.include.foot_View')

</body>
</html>
