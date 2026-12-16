<!DOCTYPE html>
<html xmlns="http://www.w3.org/1999/xhtml" lang="en">
<head>
    {{Template::renderHook('startHead')}}

    {{html(get_metas())}}
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @if ($site_logo !== 'no_photo.png')
        <link href="{{ media_thumb($site_logo, ['width' => 64, 'height' => 64]) }}" rel="shortcut icon"
            type="image/ico">
    @else
        {{html(get_favicon())}}
    @endif
    @empty($pageTitle = Template::getTitle())
        <title>{{$site_name}}</title>
    @else
        <title>{{ $pageTitle }}{{ __('igniter::admin.site_title_separator') }}{{$site_name}}</title>
    @endempty

    {{Template::renderHook('startStyles')}}

    @themeStyles

    {{Template::renderHook('endStyles')}}

    {{Template::renderHook('endHead')}}
</head>
<body class="page {{ $this->bodyClass }}">
{{Template::renderHook('startBody')}}
@if(AdminAuth::isLogged() && !$this->suppressNavigation)
    <x-igniter.admin::header :collapsed-sidebar="$this->collapseSidebar">
        {{html($this->widgets['mainmenu']->render())}}
    </x-igniter.admin::header>
@endif
<div class="container-fluid p-0 h-100 w-100">
    <div class="d-flex page-container h-100">
        @if(AdminAuth::isLogged() && !$this->suppressNavigation)
            @unless($this->collapseSidebar)<div class="sidebar border-right overflow-y-auto">@endunless
                <div
                    id="sidebarMenu"
                    class="{{ $this->collapseSidebar ? 'offcanvas' : 'offcanvas-lg' }} offcanvas-start px-2 py-3"
                    @if($this->collapseSidebar) tabindex="-1" aria-label="{{ __('igniter::admin.text_navigation') }}" @endif
                >
                    <div class="offcanvas-header">
                        <button type="button" class="btn-close" data-bs-dismiss="offcanvas" data-bs-target="#sidebarMenu" aria-label="Close"></button>
                    </div>
                    <div class="offcanvas-body">
                        {{Template::renderHook('startSidebar')}}

                        <x-igniter.admin::aside :navItems="AdminMenu::getVisibleNavItems()"/>

                        {{Template::renderHook('endSidebar')}}
                    </div>
                </div>
            @unless($this->collapseSidebar)</div>@endunless
        @endif
        <div class="page-wrapper w-100 pb-5 overflow-y-auto">
            {{Template::renderHook('startHeader')}}

            {{Template::renderHook('endHeader')}}

            <div class="page-content pb-5">
                {{Template::getBlock('body')}}
            </div>
            <div id="notification">
                {{Template::renderHook('startFlash')}}

                {{html($this->makePartial('igniter.admin::flash'))}}

                {{Template::renderHook('endFlash')}}
            </div>
        </div>
    </div>
</div>

{!! Assets::getJsVars() !!}

{{Template::renderHook('startScripts')}}

@themeScripts

{{Template::renderHook('endScripts')}}

{{Template::renderHook('endBody')}}
</body>
</html>
