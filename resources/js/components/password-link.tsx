import { Link } from '@inertiajs/react';
import { link } from '@/routes/password';

/** Beside a password asked of a signed-in user, who may never have chosen one. */
export default function PasswordLink() {
    return (
        <p className="text-sm text-muted-foreground">
            Signed up with Google, or forgot your password?{' '}
            <Link
                href={link()}
                as="button"
                className="cursor-pointer text-left text-foreground underline underline-offset-4"
            >
                Email me a link to set one
            </Link>
            . You will be signed out.
        </p>
    );
}
