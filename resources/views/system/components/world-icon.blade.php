@if(isset($navigationIconPaths[$section->dom_icon]))
    <svg class="fg-world__icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false">
        <use href="#fg-world-icon-{{ $section->id }}"/>
    </svg>
@else
    <i class="fg-world__icon {{ \App\Support\System\NavigationIcons::fallbackClass($section->dom_icon, 'fa-solid fa-folder') }}" aria-hidden="true"></i>
@endif
