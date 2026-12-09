{{-- Skeleton result cards (hotels, tours, umrah): filters on the side, image cards in the list --}}
<div class="sk-list-main" aria-hidden="true">
    <aside class="fl-skel-side sk-list-side">
        @for($g = 0; $g < 4; $g++)
            <div class="fl-skel-group"><span class="sk sk-title"></span><span class="sk sk-line"></span><span class="sk sk-line is-short"></span><span class="sk sk-line"></span></div>
        @endfor
    </aside>
    <div class="sk-list-cards">
        @for($c = 0; $c < 5; $c++)
            <article class="sk-list-card" style="--i: {{ $c }}">
                <span class="sk sk-list-img"></span>
                <div class="sk-list-body">
                    <span class="sk sk-list-title"></span>
                    <span class="sk sk-line"></span>
                    <span class="sk sk-line is-short"></span>
                    <div class="sk-list-chips"><span class="sk sk-chip"></span><span class="sk sk-chip"></span><span class="sk sk-chip"></span></div>
                </div>
                <div class="sk-list-price"><span class="sk sk-small"></span><span class="sk sk-amount"></span><span class="sk sk-book"></span></div>
            </article>
        @endfor
    </div>
</div>
