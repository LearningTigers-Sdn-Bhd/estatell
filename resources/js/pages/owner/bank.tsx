import { Head } from '@inertiajs/react';
import { Landmark } from 'lucide-react';
import { DateText } from '@/components/pms/date-text';
import { BankForm } from '@/components/pms/owner-statements/bank-form';
import { BankHistory } from '@/components/pms/owner-statements/bank-history';
import { PageHeader } from '@/components/pms/page-header';
import { Badge } from '@/components/ui/badge';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { update } from '@/routes/owner/bank';

type Props = {
    bank: App.Data.OwnerStatements.OwnerBankAccountData | null;
    history: App.Data.OwnerStatements.OwnerBankChangeData[];
    ownerProperty: App.Data.UnitOwners.OwnerSwitcherData;
};

export default function OwnerBank({ bank, history, ownerProperty }: Props) {
    const last = history[0];

    return (
        <div className="flex flex-1 flex-col gap-5 bg-card p-4 md:bg-muted/35 md:p-8">
            <Head title="Bank details" />
            <PageHeader
                title="Bank details"
                description={`Where ${ownerProperty.name} pays your statements.`}
            />
            <div className="grid min-w-0 items-start gap-5 lg:grid-cols-[minmax(0,28rem)_minmax(0,1fr)]">
                <Card>
                    <CardHeader>
                        <div className="flex items-center justify-between gap-3">
                            <CardTitle className="flex items-center gap-2">
                                <Landmark aria-hidden className="size-4" />
                                Your account
                            </CardTitle>
                            {bank ? (
                                <Badge variant="secondary">On file</Badge>
                            ) : (
                                <Badge variant="outline">Not added</Badge>
                            )}
                        </div>
                        <CardDescription>
                            {bank
                                ? 'Payments are sent to this account. The operator can see and update it too.'
                                : 'Add the account you want to be paid into. The operator uses it to pay your statements.'}
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        <BankForm
                            action={update.url({
                                property: ownerProperty.code,
                            })}
                            bank={bank}
                        />
                    </CardContent>
                </Card>
                <Card>
                    <CardHeader>
                        <CardTitle>Change history</CardTitle>
                        <CardDescription>
                            {last ? (
                                <>
                                    Last changed by{' '}
                                    {last.by === 'owner'
                                        ? 'you'
                                        : 'the operator'}{' '}
                                    on <DateText date={last.at.slice(0, 10)} />.
                                </>
                            ) : (
                                'Every change, by you or the operator, is recorded here.'
                            )}
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        <BankHistory history={history} />
                    </CardContent>
                </Card>
            </div>
        </div>
    );
}
