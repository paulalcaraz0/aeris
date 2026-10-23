const info = {
    'how-it-works': { title: 'How it works', content: '<p class="dialog-kicker"><span></span> AERIS WORKFLOW</p><p class="dialog-intro">From recorded footage to a clearer view of campus movement.</p><ol class="workflow-steps"><li><span class="workflow-number">01</span><div><strong>Sign in</strong><p>Open your secure AERIS workspace.</p></div></li><li><span class="workflow-number">02</span><div><strong>Upload footage</strong><p>Choose an aerial video and the campus area to analyze.</p></div></li><li><span class="workflow-number">03</span><div><strong>Explore results</strong><p>Review object counts, activity, and density by zone.</p></div></li></ol><div class="dialog-footnote"><span></span>Three steps · Clear, structured insights</div>' },
};

const infoDialog = document.getElementById('info-dialog');
document.querySelectorAll('[data-info]').forEach(link => {
    link.addEventListener('click', event => {
        event.preventDefault();
        const section = info[link.dataset.info];
        document.getElementById('info-title').textContent = section.title;
        document.getElementById('info-content').innerHTML = section.content;
        infoDialog.showModal();
    });
});


document.querySelectorAll('button[data-signup]').forEach(button => {
    button.addEventListener('click', () => window.location.assign('/signup'));
});

document.querySelectorAll('dialog').forEach(dialog => {
    dialog.querySelector('.close-dialog').addEventListener('click', () => dialog.close());
    dialog.addEventListener('click', event => {
        const bounds = dialog.getBoundingClientRect();
        if (event.target === dialog && (event.clientX < bounds.left || event.clientX > bounds.right || event.clientY < bounds.top || event.clientY > bounds.bottom)) dialog.close();
    });
});
