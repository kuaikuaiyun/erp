<style>
    button.link-sku-cost-info { padding: 0; border: 0; background: transparent; color: inherit; font: inherit; cursor: pointer; white-space: nowrap; }
    button.link-sku-cost-info .fa { color: #298bc2; }
    button.link-sku-cost-info[aria-expanded="true"] { color: #13669b; text-decoration: underline; }
    #link-sku-cost-formula { position: fixed; z-index: 100000; max-width: calc(100vw - 20px); box-sizing: border-box; padding: 9px 12px; border-radius: 6px; background: #16344a; color: white; font-size: 13px; line-height: 1.6; box-shadow: 0 3px 12px #15334a33; }
</style>
<div id="link-sku-cost-formula" role="tooltip" hidden>{{ __('product_requests.link_skus.sku_total_cost_formula') }}</div>
<script>
(() => {
    const tip = document.getElementById('link-sku-cost-formula');
    document.body.appendChild(tip);
    let active = null;
    let pinned = false;
    const trigger = event => event.target.closest('button.link-sku-cost-info');
    function closeTip() {
        if (!active) return;
        active.setAttribute('aria-expanded', 'false');
        active.removeAttribute('aria-describedby');
        active = null;
        pinned = false;
        tip.hidden = true;
    }
    function showTip(button, pin) {
        closeTip();
        active = button;
        pinned = pin;
        button.setAttribute('aria-expanded', String(pin));
        button.setAttribute('aria-describedby', tip.id);
        tip.hidden = false;
        const rect = button.getBoundingClientRect();
        const left = rect.left + (rect.width - tip.offsetWidth) / 2;
        tip.style.left = Math.max(10, Math.min(left, document.documentElement.clientWidth - tip.offsetWidth - 10)) + 'px';
        tip.style.top = (rect.bottom + tip.offsetHeight + 16 <= window.innerHeight
            ? rect.bottom + 8 : Math.max(8, rect.top - tip.offsetHeight - 8)) + 'px';
    }
    document.addEventListener('mouseover', event => {
        const button = trigger(event);
        if (button && !pinned && button !== active) showTip(button, false);
    });
    document.addEventListener('mouseout', event => {
        if (active && !pinned && trigger(event) === active && !active.contains(event.relatedTarget)) closeTip();
    });
    document.addEventListener('click', event => {
        const button = trigger(event);
        if (button && !(active === button && pinned)) showTip(button, true);
        else if (!tip.contains(event.target)) closeTip();
    }, true);
    document.addEventListener('keydown', event => {
        if (active && event.key === 'Escape') {
            event.stopPropagation();
            closeTip();
        }
    }, true);
    document.addEventListener('scroll', closeTip, true);
    window.addEventListener('resize', closeTip);
})();
</script>
