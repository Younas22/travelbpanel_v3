{{-- Skeleton status bar: icon, rotating messages, progress. Vars: $icon, $msgs, $note (optional) --}}
<div class="fl-skel-status" role="status">
    <span class="fl-skel-plane"><i class="fas {{ $icon }}"></i></span>
    <div>
        <b class="js-skel-msg" data-msgs='@json($msgs)'>{{ $msgs[0] }}</b>
        <div class="fl-skel-progress"><span class="js-skel-bar"></span></div>
        @if(!empty($note))<small class="fl-skel-note">{{ $note }}</small>@endif
    </div>
</div>
