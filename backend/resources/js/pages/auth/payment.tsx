import { Form, Head, Link } from '@inertiajs/react';
import { CreditCard } from 'lucide-react';
import BillingController from '@/actions/App/Http/Controllers/Organization/BillingController';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { useDateFormat } from '@/lib/datetime';
import { formatMoney } from '@/lib/money';
import { dashboard, logout } from '@/routes';

type Status = 'awaiting_first_payment' | 'active' | 'grace' | 'expired';

type Props = {
    organization: { name: string };
    status: Status;
    paidUntil: string | null;
    graceEndsAt: string | null;
    price: { amount: string; currency: string };
    canPay: boolean;
};

export default function Payment({
    organization,
    status,
    paidUntil,
    graceEndsAt,
    price,
    canPay,
}: Props) {
    const { formatDate } = useDateFormat();
    const monthlyPrice = formatMoney(price.amount, price.currency);

    const message: Record<Status, string> = {
        awaiting_first_payment: `${organization.name} is ready. Pay for the first month to start using it.`,
        active: `${organization.name} is paid until ${formatDate(paidUntil)}. Paying now adds another month after that.`,
        grace: `${organization.name}'s paid month ended on ${formatDate(paidUntil)}. Pay before ${formatDate(graceEndsAt)} to keep using it.`,
        expired: `${organization.name}'s paid month ended on ${formatDate(paidUntil)}. Pay for another month to open it again. All your data is kept.`,
    };

    return (
        <>
            <Head title="Payment" />

            <div className="grid gap-6 text-center text-sm">
                <p className="text-muted-foreground">{message[status]}</p>

                <div className="rounded-lg border p-4">
                    <div className="text-2xl font-semibold">{monthlyPrice}</div>
                    <div className="text-muted-foreground">
                        for one month · renews only when you pay again
                    </div>
                </div>

                {canPay ? (
                    <Form
                        {...BillingController.checkout.form()}
                        disableWhileProcessing
                    >
                        {({ processing }) => (
                            <Button type="submit" className="w-full">
                                {processing ? <Spinner /> : <CreditCard />}
                                Pay {monthlyPrice} with Stripe
                            </Button>
                        )}
                    </Form>
                ) : (
                    <p className="text-muted-foreground">
                        Only an admin of {organization.name} can pay. Ask your
                        admin to pay for the next month.
                    </p>
                )}

                {status === 'active' || status === 'grace' ? (
                    <Button variant="ghost" asChild>
                        <Link href={dashboard()}>Back to dashboard</Link>
                    </Button>
                ) : (
                    <Button variant="ghost" asChild>
                        <Link href={logout()} as="button">
                            Log out
                        </Link>
                    </Button>
                )}
            </div>
        </>
    );
}

Payment.layout = {
    title: 'Monthly payment',
    description: '',
};
