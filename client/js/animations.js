document.addEventListener('DOMContentLoaded', function () {
    const revealItems = document.querySelectorAll('.reveal');
    if (!revealItems.length) return;

    let seq = 0;
    revealItems.forEach(el => {
        const customDelay = el.getAttribute('data-delay');
        const delayMs = customDelay ? parseInt(customDelay, 10) : Math.min(seq * 70, 420);
        el.style.setProperty('--reveal-delay', Number.isNaN(delayMs) ? '0ms' : `${delayMs}ms`);
        seq += 1;
    });

    const observer = new IntersectionObserver((entries, obs) => {
        entries.forEach(entry => {
            if (entry.isIntersecting) {
                entry.target.classList.add('reveal-in');
                obs.unobserve(entry.target);
            }
        });
    }, {
        threshold: 0.14,
        rootMargin: '0px 0px -8% 0px'
    });

    revealItems.forEach(el => observer.observe(el));
});
