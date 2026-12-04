const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {chromium} = require(process.argv[2] || 'playwright');
const backend = path.resolve(__dirname, '../..');
const script = fs.readFileSync(path.join(backend, 'public/js/dashboard.js'), 'utf8');
const renderer = script.slice(script.indexOf('    function renderLineChart(result)'), script.indexOf('    function renderAnalysis(detail)'));
const points = Array.from({length: 31}, (_, i) => ({frame: i * 20, detections: 3 + i % 7}));

(async () => {
    const browser = await chromium.launch({headless: true});
    try {
        const page = await browser.newPage();
        for (const width of [1440, 2048, 1024, 760, 375]) {
            for (const zoom of [1, 1.75]) {
                await page.setViewportSize({width, height: 1000});
                await page.setContent(`<html><head><base href="http://127.0.0.1:8000/"><link rel="stylesheet" href="css/dashboard.css"><link rel="stylesheet" href="css/dashboard-fonts.css"><link rel="stylesheet" href="css/admin-dashboard.css"></head><body class="admin-dashboard"><main class="dashboard-shell"><div class="workspace-content"><section id="section-overview"><div class="analytics-grid"><article class="panel traffic-panel"><div class="panel-heading"><div><h2>Traffic Density Overview</h2><p>Sampled detections</p></div><span class="chip">Sampled frames</span></div><div class="chart-legend"><span>Detections / sampled frame</span><span>Pedestrians + vehicles</span></div><div class="line-chart" id="line-chart"></div></article></div></section></div></main></body></html>`);
                await page.evaluate(({renderer, points, zoom}) => {
                    document.body.style.zoom = zoom;
                    const render = new Function('$', renderer + '; return renderLineChart;')(id => document.getElementById(id));
                    render({series: points});
                }, {renderer, points, zoom});
                await page.evaluate(() => document.fonts.ready);
                const bounds = await page.evaluate(() => {
                    const panel = document.querySelector('.traffic-panel').getBoundingClientRect();
                    const chart = document.querySelector('.line-chart').getBoundingClientRect();
                    const svg = document.querySelector('.line-chart svg').getBoundingClientRect();
                    return {panel: {left: panel.left, top: panel.top, right: panel.right, bottom: panel.bottom},
                        chart: {width: chart.width, height: chart.height}, svg: {width: svg.width, height: svg.height},
                        labels: [...document.querySelectorAll('.line-chart text')].map(el => {
                            const box = el.getBoundingClientRect();
                            return {text: el.textContent, left: box.left, top: box.top, right: box.right, bottom: box.bottom};
                        })};
                });
                for (const label of bounds.labels) {
                    assert.ok(label.left >= bounds.panel.left && label.right <= bounds.panel.right && label.top >= bounds.panel.top && label.bottom <= bounds.panel.bottom,
                        `Label ${label.text} escaped the panel at ${width}px / zoom ${zoom}: ${JSON.stringify(bounds)}`);
                }
                assert.ok(bounds.svg.height <= bounds.chart.height + 1, `SVG exceeds chart height at ${width}px / zoom ${zoom}`);
                assert.ok(bounds.chart.height <= 181 * zoom, `Chart grows unnecessarily tall at ${width}px / zoom ${zoom}`);
            }
        }
        console.log('Chart labels stay inside the panel at five viewport widths and two zoom levels.');
    } finally { await browser.close(); }
})().catch(error => { console.error(error); process.exitCode = 1; });
