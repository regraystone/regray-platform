import { about, contact, rewards, showroom } from '@/routes';
import blogs from '@/routes/blogs';
import brands from '@/routes/brands';

/** The main sections of the website, as the header and the phone menu list them. */
export const primaryLinks = [
    { label: 'Our brands', href: brands.index() },
    { label: 'Blogs', href: blogs.index() },
    { label: 'Rewards', href: rewards() },
    { label: 'Contact', href: contact() },
];

/** The pages under Discover. */
export const discoverLinks = [
    { label: 'About Us', href: about() },
    { label: 'Showroom', href: showroom() },
    { label: 'Careers', href: `${about.url()}#careers` },
];
