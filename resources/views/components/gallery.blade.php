@php $slides = $slides(); @endphp
<div {{ $attributes->merge(['class' => 'ml-gallery']) }} id="{{ $id }}" style="display:grid;gap:.75rem;grid-template-columns:repeat({{ $columns }},minmax(0,1fr))">
    @foreach ($slides as $i => $slide)
        <a href="{{ $slide['full'] }}" data-index="{{ $i }}" style="display:block;overflow:hidden;border-radius:.75rem">
            <img src="{{ $slide['thumb'] }}" alt="{{ $slide['alt'] }}" loading="lazy" decoding="async" style="width:100%;aspect-ratio:1;object-fit:cover;display:block" />
        </a>
    @endforeach
</div>
<script>
    (() => {
        const root = document.getElementById(@js($id));
        const slides = @js($slides);
        let index = 0, box, img, cap, startX = null;

        const show = (i) => {
            index = (i + slides.length) % slides.length;
            img.src = slides[index].full;
            img.srcset = slides[index].srcset || '';
            img.alt = slides[index].alt;
            cap.textContent = slides[index].caption || '';
        };
        const close = () => { box?.remove(); box = null; document.removeEventListener('keydown', onKey); };
        const onKey = (e) => {
            if (e.key === 'Escape') close();
            if (e.key === 'ArrowRight') show(index + (document.dir === 'rtl' ? -1 : 1));
            if (e.key === 'ArrowLeft') show(index + (document.dir === 'rtl' ? 1 : -1));
        };
        const button = (label, css, fn) => {
            const b = document.createElement('button');
            b.type = 'button'; b.textContent = label; b.setAttribute('aria-label', label);
            b.style.cssText = 'position:absolute;background:rgba(255,255,255,.15);color:#fff;border:0;border-radius:999px;width:44px;height:44px;font-size:22px;cursor:pointer;' + css;
            b.onclick = (e) => { e.stopPropagation(); fn(); };
            return b;
        };

        root.addEventListener('click', (e) => {
            const link = e.target.closest('a[data-index]');
            if (!link) return;
            e.preventDefault();

            box = document.createElement('div');
            box.setAttribute('role', 'dialog');
            box.style.cssText = 'position:fixed;inset:0;z-index:9999;background:rgba(3,7,18,.92);display:flex;flex-direction:column;align-items:center;justify-content:center;padding:1rem';
            img = document.createElement('img');
            img.style.cssText = 'max-width:100%;max-height:85vh;object-fit:contain;border-radius:.5rem';
            cap = document.createElement('p');
            cap.style.cssText = 'color:#e5e7eb;margin-top:.75rem;font-size:.9rem;text-align:center';
            box.append(img, cap,
                button('×', 'top:1rem;inset-inline-end:1rem', close),
                ...(slides.length > 1 ? [button('‹', 'top:50%;left:1rem', () => show(index - 1)), button('›', 'top:50%;right:1rem', () => show(index + 1))] : []));
            box.onclick = close;
            box.addEventListener('touchstart', (t) => startX = t.touches[0].clientX, { passive: true });
            box.addEventListener('touchend', (t) => {
                if (startX === null) return;
                const dx = t.changedTouches[0].clientX - startX;
                if (Math.abs(dx) > 50) show(index + (dx < 0 ? 1 : -1));
                startX = null;
            });
            document.body.append(box);
            document.addEventListener('keydown', onKey);
            show(Number(link.dataset.index));
        });
    })();
</script>
