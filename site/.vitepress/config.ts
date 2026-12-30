import { defineConfig } from 'vitepress'

import packages from '../scripts/packages.json'

const SITE_URL = 'https://rasuvaeff.github.io/ab-testing/'
const REPO = 'https://github.com/rasuvaeff/ab-testing'

// Ordered the way a test is run: set up, decide, record, deliver, read.
const sidebar = [
    {
        text: 'Introduction',
        items: [
            { text: 'Getting started', link: '/guide/getting-started' },
            { text: 'Choosing packages', link: '/guide/choosing' },
        ],
    },
    {
        text: 'Who sees what',
        items: [
            { text: 'Assignment', link: '/guide/assignment' },
            { text: 'Targeting', link: '/guide/targeting' },
            { text: 'Keeping the variant', link: '/guide/sticky' },
            { text: 'Visitors, cookies, sign-in', link: '/guide/visitors' },
        ],
    },
    {
        text: 'What happened',
        items: [
            { text: 'Exposures, orders, refunds', link: '/guide/events' },
            { text: 'Delivery', link: '/guide/delivery' },
        ],
    },
    {
        text: 'What it means',
        items: [
            { text: 'The report', link: '/guide/report' },
            { text: 'The verdict', link: '/guide/verdict' },
        ],
    },
    {
        text: 'Yii3',
        items: [
            { text: 'Wiring', link: '/guide/yii3' },
            { text: 'Running a test from the console', link: '/guide/operating' },
        ],
    },
    {
        text: 'Packages',
        collapsed: false,
        items: packages.map((pkg) => ({ text: pkg.name.replace('rasuvaeff/', ''), link: `/packages/${pkg.slug}` })),
    },
    {
        text: 'Reference',
        items: [
            { text: 'Contract v1', link: '/contract' },
            { text: 'API reference', link: '/api/' },
            ...packages.map((pkg) => ({ text: `llms.txt — ${pkg.title}`, link: `/llms/${pkg.slug}` })),
        ],
    },
]

export default defineConfig({
    title: 'A/B testing for PHP',
    description:
        'A/B testing for PHP from the first page view to the verdict: deterministic assignment, targeting, events with revenue and refunds, a ClickHouse report and statistics that may be looked at every day.',
    base: '/ab-testing/',
    cleanUrls: true,
    lastUpdated: true,
    sitemap: { hostname: SITE_URL },
    // siblings/ holds the four checked-out sibling repositories and their own
    // vendor/ trees: a third-party CHANGELOG in there must never become a page.
    srcExclude: ['siblings/**', 'node_modules/**', '**/*.ru.md', 'scripts/**'],
    head: [
        ['link', { rel: 'icon', type: 'image/svg+xml', href: '/ab-testing/favicon.svg' }],
        ['meta', { name: 'theme-color', content: '#0F766E' }],
        ['meta', { property: 'og:type', content: 'website' }],
        ['meta', { property: 'og:site_name', content: 'A/B testing for PHP' }],
        ['meta', { name: 'twitter:card', content: 'summary' }],
    ],
    transformHead: ({ pageData, title, description }) => {
        const clean = pageData.relativePath.replace(/\.md$/, '').replace(/(^|\/)index$/, '$1')
        const url = SITE_URL + clean

        return [
            ['link', { rel: 'canonical', href: url }],
            ['meta', { property: 'og:title', content: title }],
            ['meta', { property: 'og:description', content: description }],
            ['meta', { property: 'og:url', content: url }],
            ['meta', { name: 'twitter:title', content: title }],
            ['meta', { name: 'twitter:description', content: description }],
        ]
    },
    themeConfig: {
        logo: '/logo-mark.svg',
        nav: [
            { text: 'Guide', link: '/guide/getting-started' },
            { text: 'Packages', link: '/packages/core' },
            { text: 'API', link: '/api/' },
        ],
        sidebar: { '/': sidebar },
        search: { provider: 'local' },
        outline: { level: [2, 3], label: 'On this page' },
        socialLinks: [{ icon: 'github', link: REPO }],
        editLink: {
            pattern: `${REPO}/edit/master/site/:path`,
        },
    },
})
