const memberTabList = document.getElementById('member-tabs');
const memberTabs = Array.from(memberTabList.querySelectorAll('a'));
const memberPanels = memberTabs.map(tab => document.getElementById(tab.hash.slice(1)));

memberTabList.setAttribute('role', 'tablist');
memberTabs.forEach((tab, index) => {
    const panel = memberPanels[index];
    tab.setAttribute('role', 'tab');
    tab.setAttribute('aria-controls', panel.id);
    panel.setAttribute('role', 'tabpanel');
    panel.setAttribute('aria-labelledby', tab.id);
});

function selectMemberTab(index) {
    memberTabs.forEach((tab, tabIndex) => {
        const selected = tabIndex === index;
        tab.setAttribute('aria-selected', String(selected));
        tab.tabIndex = selected ? 0 : -1;
        memberPanels[tabIndex].hidden = !selected;
    });
}

function selectMemberTabFromHash() {
    const index = memberTabs.findIndex(tab => tab.hash === window.location.hash);
    selectMemberTab(index < 0 ? 0 : index);
}

function activateMemberTab(index) {
    const tab = memberTabs[index];
    selectMemberTab(index);
    if (window.location.hash !== tab.hash) {
        window.history.pushState(null, '', tab.hash);
    }
    tab.focus();
}

memberTabs.forEach((tab, index) => {
    tab.addEventListener('click', event => {
        if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) {
            return;
        }
        event.preventDefault();
        activateMemberTab(index);
    });

    tab.addEventListener('keydown', event => {
        const last = memberTabs.length - 1;
        let next;
        switch (event.key) {
            case 'ArrowLeft': next = index === 0 ? last : index - 1; break;
            case 'ArrowRight': next = index === last ? 0 : index + 1; break;
            case 'Home': next = 0; break;
            case 'End': next = last; break;
            case ' ': next = index; break;
            default: return;
        }
        event.preventDefault();
        activateMemberTab(next);
    });
});

selectMemberTabFromHash();
window.addEventListener('hashchange', selectMemberTabFromHash);
