// Documentation site: `npx vitepress dev docs` (or `build`). English and Persian.
export default {
    title: 'Filament Media Library',
    description: 'The complete media library for Filament 4 and 5',
    cleanUrls: true,
    locales: {
        root: { label: 'English', lang: 'en' },
        fa: { label: 'فارسی', lang: 'fa', dir: 'rtl', link: '/fa/' },
    },
    themeConfig: {
        nav: [
            { text: 'Guide', link: '/installation' },
            { text: 'Reference', link: '/configuration' },
        ],
        sidebar: [
            {
                text: 'Getting started',
                items: [
                    { text: 'Introduction', link: '/' },
                    { text: 'Installation', link: '/installation' },
                    { text: 'Storage modes', link: '/modes' },
                    { text: 'Upgrading from 1.x', link: '/upgrading' },
                ],
            },
            {
                text: 'Using it',
                items: [
                    { text: 'Form field', link: '/forms' },
                    { text: 'Tables & infolists', link: '/tables' },
                    { text: 'Collections on any model', link: '/collections' },
                    { text: 'Rich editor', link: '/rich-editor' },
                    { text: 'On the website (Blade)', link: '/frontend' },
                ],
            },
            {
                text: 'Features',
                items: [
                    { text: 'Uploads', link: '/uploads' },
                    { text: 'Conversions & responsive images', link: '/conversions' },
                    { text: 'Image editor', link: '/editor' },
                    { text: 'Folders, access & tenancy', link: '/access' },
                    { text: 'Sources & the disk driver', link: '/sources' },
                    { text: 'Security', link: '/security' },
                ],
            },
            {
                text: 'Reference',
                items: [
                    { text: 'Configuration', link: '/configuration' },
                    { text: 'Events & custom actions', link: '/extending' },
                    { text: 'Commands', link: '/commands' },
                ],
            },
        ],
    },
};
