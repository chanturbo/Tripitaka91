const catalogTopics = document.querySelector('.catalog-content .catalog-list');

if (catalogTopics) {
    const status = document.getElementById('catalog-share-status');
    let statusTimer;

    catalogTopics.addEventListener('click', async event => {
        const button = event.target.closest('[data-topic-action]');
        if (!button) {
            return;
        }

        const link = button.closest('.catalog-topic-item').querySelector('.catalog-topic-link');
        const url = link.href;
        if (button.dataset.topicAction === 'share' && navigator.share) {
            try {
                await navigator.share({ title: link.textContent.trim(), url });
                return;
            } catch (error) {
                if (error.name === 'AbortError') {
                    return;
                }
            }
        }

        try {
            await navigator.clipboard.writeText(url);
        } catch {
            window.prompt('คัดลอกลิงก์หัวข้อนี้', url);
            return;
        }

        clearTimeout(statusTimer);
        status.textContent = 'คัดลอกลิงก์แล้ว';
        statusTimer = setTimeout(() => { status.textContent = ''; }, 2500);
    });
}
