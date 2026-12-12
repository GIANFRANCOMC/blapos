<span class="{{ $iconClass ?? 'fg-context__page-icon' }}" aria-hidden="true">
    @if(isset($navigationIconPaths[$subSection->dom_icon]))
        <svg class="fg-submodule-icon" viewBox="0 0 24 24" focusable="false">
            <use href="#fg-submodule-icon-{{ $subSection->id }}"/>
        </svg>
    @else
        <i class="{{ \App\Support\System\NavigationIcons::fallbackClass($subSection->dom_icon, 'fa-regular fa-file') }}"></i>
    @endif
</span>
