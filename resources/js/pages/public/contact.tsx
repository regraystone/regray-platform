import { Head, Link, usePage } from '@inertiajs/react';
import { ArrowUpRight, Mail, Phone } from 'lucide-react';
import { company } from '@/components/public/contact-details';
import { socials } from '@/components/public/social-links';
import { dashboard, login } from '@/routes';

const mapUrl =
    'https://maps.google.com/?q=Calcan+Building+1195+Chino+Roces+Avenue+Makati';

const solid =
    'inline-flex min-h-13 items-center justify-center rounded-md bg-foreground px-7 py-3.5 text-center text-base font-semibold text-background transition-colors hover:bg-foreground/80';
const outline =
    'inline-flex min-h-13 items-center justify-center rounded-md border border-foreground px-7 py-3.5 text-center text-base font-semibold transition-colors hover:bg-foreground hover:text-background';
const heading =
    'font-display text-[clamp(1.75rem,2.6vw,2.5rem)] leading-[1.15] font-light text-balance';
const muted =
    'text-[1.0625rem] leading-relaxed text-pretty text-muted-foreground';
const contactCard =
    'flex min-h-16 items-center justify-center gap-3 border border-border bg-background px-5 py-4 text-[1.0625rem] font-medium transition-colors hover:border-foreground';

function mailto(subject: string): string {
    return `mailto:${company.email}?subject=${encodeURIComponent(subject)}`;
}

export default function Contact() {
    const { auth } = usePage().props;
    // Messaging, quotations and visits need an account: a guest signs in first.
    const account = auth.user ? dashboard() : login();

    const help = [
        {
            id: 'general',
            title: 'General inquiries',
            text: 'Questions about our stones, brands or services? Email or message our team.',
            actions: (
                <>
                    <a href={mailto('General inquiry')} className={solid}>
                        Email us
                    </a>
                    <Link href={account} className={outline}>
                        Message us
                    </Link>
                </>
            ),
        },
        {
            id: 'sales',
            title: 'Sales & quotations',
            text: 'Tell us what you need. We visit to measure your space, send you a clear price, and keep you updated by email.',
            actions: (
                <>
                    <Link href={account} className={solid}>
                        Request a quotation
                    </Link>
                    <Link href={account} className={outline}>
                        Book a visit
                    </Link>
                </>
            ),
        },
        {
            id: 'trade',
            title: 'Architect & designer partnerships',
            text: 'Specifying stone, kitchens, wardrobes or doors for a client? Tell us about your practice and your projects.',
            actions: (
                <a
                    href={mailto('Architect & designer partnership')}
                    className={solid}
                >
                    Email the team
                </a>
            ),
        },
        {
            id: 'business',
            title: 'Supplier & business inquiries',
            text: 'Quarries, suppliers and businesses who would like to work with Regray: email us with what you offer.',
            actions: (
                <a
                    href={mailto('Supplier & business inquiry')}
                    className={solid}
                >
                    Email the team
                </a>
            ),
        },
    ];

    return (
        <>
            <Head title="Contact us" />
            <section aria-labelledby="contact-title" className="px-4 sm:px-8">
                <div className="relative h-[min(60svh,34rem)] min-h-80 overflow-hidden rounded-md bg-night text-white">
                    <img
                        src="/images/site/home-contact.jpg"
                        alt=""
                        fetchPriority="high"
                        className="size-full object-cover object-[center_60%]"
                    />
                    <div
                        aria-hidden
                        className="absolute inset-0 bg-[linear-gradient(180deg,rgb(0_0_0/0)_35%,rgb(0_0_0/0.65)_100%)]"
                    />
                    <div className="absolute inset-x-[clamp(1.25rem,4vw,4rem)] bottom-[clamp(1.75rem,5vw,3.5rem)] flex flex-col gap-3">
                        <p className="text-[0.9375rem] font-semibold tracking-[0.04em] uppercase">
                            Regray
                        </p>
                        <h1
                            id="contact-title"
                            className="font-display text-[clamp(2.5rem,5vw,4.5rem)] leading-none font-light"
                        >
                            Contact us
                        </h1>
                    </div>
                </div>
            </section>

            <section
                id="info"
                aria-labelledby="contact-team"
                className="scroll-mt-24 px-4 pt-[clamp(3rem,6vw,5rem)] sm:px-8"
            >
                <div className="flex flex-col items-center gap-[clamp(2rem,4vw,3rem)] rounded-md bg-muted px-[clamp(1.25rem,4vw,3rem)] py-[clamp(3rem,6vw,5rem)] text-center">
                    <div className="flex flex-col items-center gap-4">
                        <h2 id="contact-team" className={heading}>
                            Speak with our team
                        </h2>
                        <p className="max-w-170 text-[1.0625rem] leading-relaxed text-pretty">
                            Have a question? Our team is ready to guide you,
                            answer your questions and help with your project.
                        </p>
                    </div>
                    <div className="grid w-full max-w-6xl grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-[1fr_1fr_1fr_1.4fr]">
                        {company.phones.map((phone) => (
                            <a
                                key={phone.href}
                                href={phone.href}
                                className={contactCard}
                            >
                                <Phone
                                    className="size-5 shrink-0"
                                    aria-hidden
                                />
                                <span className="break-all">{phone.label}</span>
                            </a>
                        ))}
                        <a
                            href={`mailto:${company.email}`}
                            className={contactCard}
                        >
                            <Mail className="size-5 shrink-0" aria-hidden />
                            <span className="break-all">{company.email}</span>
                        </a>
                    </div>
                </div>
            </section>

            <section
                aria-labelledby="contact-follow"
                className="px-4 pt-[clamp(1.5rem,3vw,2.5rem)] sm:px-8"
            >
                <div className="relative overflow-hidden rounded-md bg-night px-[clamp(1.25rem,4vw,3rem)] py-[clamp(3.5rem,7vw,6rem)] text-white">
                    <img
                        src="/images/site/contact-follow.jpg"
                        alt=""
                        loading="lazy"
                        className="absolute inset-0 size-full object-cover"
                    />
                    <div aria-hidden className="absolute inset-0 bg-black/60" />
                    <div className="relative flex flex-col items-center gap-[clamp(2rem,4vw,3rem)] text-center">
                        <h2
                            id="contact-follow"
                            className={`max-w-170 ${heading}`}
                        >
                            Follow us and discover the beauty of natural stone
                        </h2>
                        <ul className="grid w-full max-w-160 grid-cols-1 gap-3 min-[420px]:grid-cols-2">
                            {socials.map((social) => (
                                <li key={social.platform}>
                                    <a
                                        href={social.url}
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        className="flex min-h-14 items-center justify-center gap-3 border border-white/45 bg-black/15 px-5 text-[1.0625rem] font-medium transition-colors hover:border-white hover:bg-white hover:text-black"
                                    >
                                        {social.icon}
                                        {social.name}
                                        <span className="sr-only">
                                            (opens in a new tab)
                                        </span>
                                    </a>
                                </li>
                            ))}
                        </ul>
                    </div>
                </div>
            </section>

            <section
                id="showroom"
                aria-labelledby="contact-showroom"
                className="scroll-mt-24 px-4 pt-[clamp(3rem,6vw,5rem)] sm:px-8"
            >
                <a
                    href={mapUrl}
                    target="_blank"
                    rel="noopener noreferrer"
                    aria-label="Map of the Regray showroom in Makati (opens in a new tab)"
                    className="relative block aspect-16/9 overflow-hidden rounded-md bg-muted sm:aspect-21/9"
                >
                    <img
                        src="/images/site/home-showroom.jpg"
                        alt=""
                        loading="lazy"
                        className="size-full object-cover"
                    />
                    <span className="absolute bottom-4 left-4 inline-flex items-center rounded-md bg-background px-4 py-2.5 text-[0.9375rem] font-semibold text-foreground">
                        Open the map
                        <ArrowUpRight className="ml-1.5 size-4" aria-hidden />
                    </span>
                </a>
                <div className="mx-auto flex max-w-190 flex-col items-center gap-4 pt-[clamp(2rem,4vw,3rem)] text-center">
                    <h2 id="contact-showroom" className={heading}>
                        Visit our showroom
                    </h2>
                    <p className={muted}>
                        See and touch our stones, kitchens and furniture in
                        person, at our showroom in Makati.
                    </p>
                    <p className="text-[1.0625rem] font-semibold">
                        {company.hours}
                    </p>
                    <p className={muted}>{company.address}</p>
                    <div className="mt-2 flex w-full flex-col justify-center gap-3 sm:w-auto sm:flex-row">
                        <a
                            href={mapUrl}
                            target="_blank"
                            rel="noopener noreferrer"
                            className={solid}
                        >
                            Get directions
                            <ArrowUpRight
                                className="ml-1.5 size-4"
                                aria-hidden
                            />
                            <span className="sr-only">
                                (opens in a new tab)
                            </span>
                        </a>
                        <Link href={account} className={outline}>
                            Book a visit
                        </Link>
                    </div>
                </div>
            </section>

            <section
                aria-labelledby="contact-help"
                className="px-4 pt-[clamp(4.5rem,8vw,7rem)] pb-[clamp(5rem,9vw,8rem)] sm:px-8"
            >
                <h2
                    id="contact-help"
                    className={`mb-[clamp(2rem,4vw,3rem)] text-center ${heading}`}
                >
                    How can we help?
                </h2>
                <div className="mx-auto grid max-w-6xl grid-cols-1 gap-x-12 gap-y-12 md:grid-cols-2">
                    {help.map((item) => (
                        <section
                            key={item.id}
                            id={item.id}
                            aria-labelledby={`contact-${item.id}`}
                            className="flex scroll-mt-24 flex-col gap-4 border-t border-foreground pt-6"
                        >
                            <h3
                                id={`contact-${item.id}`}
                                className="font-display text-[clamp(1.25rem,1.6vw,1.5rem)] font-light"
                            >
                                {item.title}
                            </h3>
                            <p className={muted}>{item.text}</p>
                            <div className="mt-1 flex flex-wrap gap-3">
                                {item.actions}
                            </div>
                        </section>
                    ))}
                </div>
            </section>
        </>
    );
}
