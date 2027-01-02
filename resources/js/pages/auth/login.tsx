import { Form, Head } from '@inertiajs/react';
import InputError from '@/components/input-error';
import PasskeyVerify from '@/components/passkey-verify';
import PasswordInput from '@/components/password-input';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { useI18n } from '@/lib/i18n';
import { store } from '@/routes/login';
import { request } from '@/routes/password';

type Props = {
    status?: string;
    canResetPassword: boolean;
};

export default function Login({ status, canResetPassword }: Props) {
    const { tr } = useI18n();

    return (
        <>
            <Head title={tr('Connexion')} />

            {status && (
                <p
                    role="status"
                    className="mb-6 rounded-lg border border-amber-300 bg-amber-50 p-3 text-sm font-medium text-amber-900"
                >
                    {status}
                </p>
            )}

            <PasskeyVerify
                label={tr('Se connecter avec une clé d’accès')}
                loadingLabel={tr('Vérification…')}
                separator={tr('ou avec votre mot de passe')}
                errorLabel={tr(
                    'La clé d’accès n’a pas pu être vérifiée. Réessayez ou utilisez votre mot de passe.',
                )}
            />

            <Form
                {...store.form()}
                resetOnSuccess={['password']}
                resetOnError={['password']}
                className="flex flex-col gap-6"
            >
                {({ processing, errors }) => (
                    <>
                        <div className="grid gap-6">
                            <div className="grid gap-2">
                                <Label htmlFor="email">
                                    {tr('E-mail ou numéro de téléphone')}
                                </Label>
                                <Input
                                    id="email"
                                    type="text"
                                    name="email"
                                    required
                                    autoFocus
                                    tabIndex={1}
                                    autoComplete="username"
                                    placeholder="vous@etskabanda.cd ou +243…"
                                    aria-invalid={Boolean(errors.email)}
                                    aria-describedby="email-erreur"
                                />
                                <InputError
                                    id="email-erreur"
                                    role="alert"
                                    message={errors.email}
                                    className="font-medium text-red-700 dark:text-red-700"
                                />
                            </div>

                            <div className="grid gap-2">
                                <div className="flex flex-wrap items-center gap-x-3 gap-y-1">
                                    <Label htmlFor="password">
                                        {tr('Mot de passe')}
                                    </Label>
                                    {canResetPassword && (
                                        <TextLink
                                            href={request()}
                                            className="ml-auto text-xs font-semibold text-[#245c3e] sm:text-sm dark:text-[#245c3e]"
                                            tabIndex={5}
                                        >
                                            {tr('Mot de passe oublié ?')}
                                        </TextLink>
                                    )}
                                </div>
                                <PasswordInput
                                    id="password"
                                    name="password"
                                    required
                                    tabIndex={2}
                                    autoComplete="current-password"
                                    placeholder={tr('Votre mot de passe')}
                                    aria-invalid={Boolean(errors.password)}
                                    aria-describedby="password-erreur"
                                />
                                <InputError
                                    id="password-erreur"
                                    role="alert"
                                    message={errors.password}
                                    className="font-medium text-red-700 dark:text-red-700"
                                />
                            </div>

                            <div className="flex items-center space-x-3">
                                <Checkbox
                                    id="remember"
                                    name="remember"
                                    tabIndex={3}
                                />
                                <Label htmlFor="remember">
                                    {tr('Rester connecté')}
                                </Label>
                            </div>

                            <Button
                                type="submit"
                                className="mt-4 w-full bg-[#174a31] py-5 text-white hover:bg-[#123d28]"
                                tabIndex={4}
                                disabled={processing}
                                data-test="login-button"
                            >
                                {processing && <Spinner />}
                                {tr('Se connecter')}
                            </Button>
                        </div>
                    </>
                )}
            </Form>
        </>
    );
}

Login.layout = {
    title: 'Bienvenue à la ferme',
    description:
        'Connectez-vous pour accéder au tableau de pilotage et aux données opérationnelles.',
};
