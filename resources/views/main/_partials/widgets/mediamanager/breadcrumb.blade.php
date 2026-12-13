<ol class="breadcrumb py-2">
    @foreach($breadcrumbs as $key => $breadcrumb)
        @if ($key == count($breadcrumbs) - 1)
            <li class="breadcrumb-item active" aria-current="page">{!! $breadcrumb['name'] !!}</li>
        @else
            <li class="breadcrumb-item">
                <a
                    role="button"
                    class="link-underline link-dark"
                    data-media-breadcrumb
                    data-path="{{ $breadcrumb['link'] ?? \Igniter\Main\Widgets\MediaManager::ROOT_FOLDER }}"
                >{!! $breadcrumb['name'] !!}</a>
            </li>
        @endif
    @endforeach
</ol>
