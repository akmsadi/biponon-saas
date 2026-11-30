import { Form, Head } from '@inertiajs/react';
import { CreditCard, ExternalLink } from 'lucide-react';
import BillingController from '@/actions/App/Http/Controllers/Organization/BillingController';
import Heading from '@/components/heading';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { useDateFormat } from '@/lib/datetime';
import { formatMoney } from '@/lib/money';

type Payment = {
    id: number;
    paid_at: string;
    period_starts_at: string;
    period_ends_at: string;
    amount: string;
    currency: string;
    paid_by: string | null;
    receipt_url: string | null;
};

type Props = {
    status: 'active' | 'grace';
    paidUntil: string;
    graceEndsAt: string;
    price: { amount: string; currency: string };
    payments: Payment[];
};

export default function BillingSettings({
    status,
    paidUntil,
    graceEndsAt,
    price,
    payments,
}: Props) {
    const { formatDate } = useDateFormat();
    const monthlyPrice = formatMoney(price.amount, price.currency);

    return (
        <>
            <Head title="Billing" />

            <div className="space-y-6">
                <Heading
                    variant="small"
                    title="Billing"
                    description={`${monthlyPrice} per month, paid one month at a time. Nothing renews automatically.`}
                />

                <dl className="grid gap-3 rounded-lg border p-4 text-sm">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <dt className="text-muted-foreground">Status</dt>
                        <dd>
                            {status === 'active' ? (
                                <Badge variant="secondary">Paid</Badge>
                            ) : (
                                <Badge variant="destructive">
                                    Payment overdue
                                </Badge>
                            )}
                        </dd>
                    </div>
                    <div className="flex flex-wrap justify-between gap-2">
                        <dt className="text-muted-foreground">
                            {status === 'active'
                                ? 'Paid until'
                                : 'Paid month ended'}
                        </dt>
                        <dd className="font-medium">{formatDate(paidUntil)}</dd>
                    </div>
                    <div className="flex flex-wrap justify-between gap-2">
                        <dt className="text-muted-foreground">
                            Access stops if unpaid
                        </dt>
                        <dd className="font-medium">
                            {formatDate(graceEndsAt)}
                        </dd>
                    </div>
                </dl>

                <Form
                    {...BillingController.checkout.form()}
                    disableWhileProcessing
                >
                    {({ processing }) => (
                        <div className="space-y-2">
                            <Button type="submit">
                                {processing ? <Spinner /> : <CreditCard />}
                                Pay {monthlyPrice} for another month
                            </Button>
                            <p className="text-sm text-muted-foreground">
                                {status === 'active'
                                    ? 'Paying now adds a month after the one already paid.'
                                    : 'Paying now starts a new month today.'}
                            </p>
                        </div>
                    )}
                </Form>
            </div>

            <div className="space-y-4">
                <Heading
                    variant="small"
                    title="Payment history"
                    description="Each payment and the month it bought."
                />

                <div className="overflow-x-auto rounded-lg border">
                    <table className="w-full text-sm">
                        <thead className="border-b bg-muted/50 text-left text-muted-foreground">
                            <tr>
                                <th className="px-3 py-2 font-medium">Paid</th>
                                <th className="px-3 py-2 font-medium">
                                    Period
                                </th>
                                <th className="px-3 py-2 text-right font-medium">
                                    Amount
                                </th>
                                <th className="px-3 py-2">
                                    <span className="sr-only">Receipt</span>
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            {payments.length === 0 && (
                                <tr>
                                    <td
                                        colSpan={4}
                                        className="px-3 py-6 text-center text-muted-foreground"
                                    >
                                        No payments yet.
                                    </td>
                                </tr>
                            )}
                            {payments.map((payment) => (
                                <tr
                                    key={payment.id}
                                    className="border-b last:border-0"
                                >
                                    <td className="px-3 py-2">
                                        <div>{formatDate(payment.paid_at)}</div>
                                        {payment.paid_by && (
                                            <div className="text-xs text-muted-foreground">
                                                {payment.paid_by}
                                            </div>
                                        )}
                                    </td>
                                    <td className="px-3 py-2 whitespace-nowrap">
                                        {formatDate(payment.period_starts_at)} –{' '}
                                        {formatDate(payment.period_ends_at)}
                                    </td>
                                    <td className="px-3 py-2 text-right whitespace-nowrap">
                                        {formatMoney(
                                            payment.amount,
                                            payment.currency,
                                        )}
                                    </td>
                                    <td className="px-3 py-2 text-right">
                                        {payment.receipt_url && (
                                            <a
                                                href={payment.receipt_url}
                                                target="_blank"
                                                rel="noreferrer"
                                                className="inline-flex items-center gap-1 underline underline-offset-4"
                                            >
                                                Receipt
                                                <ExternalLink className="size-3" />
                                            </a>
                                        )}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            </div>
        </>
    );
}
