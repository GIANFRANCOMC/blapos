<svg id="{{ $spriteId }}-sprite" class="fg-submodule-icon-sprite" width="0" height="0" aria-hidden="true" focusable="false">
    @foreach($entries as $entry)
        @if($paths = $navigationIconPaths[$entry->dom_icon] ?? null)
            <symbol id="{{ $spriteId }}-{{ $entry->id }}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="{{ $strokeWidth }}"
                    stroke-linecap="round" stroke-linejoin="round">
                @foreach($paths as $path)
                    <path d="{{ $path }}"/>
                @endforeach
            </symbol>
        @endif
    @endforeach
</svg>
