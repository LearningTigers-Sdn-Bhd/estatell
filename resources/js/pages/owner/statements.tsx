import { Head } from '@inertiajs/react';
import { StatementForecast } from '@/components/pms/owner/statement-forecast';
import { StatementList } from '@/components/pms/owner/statement-list';
import { PageHeader } from '@/components/pms/page-header';
import { statements as statementsRoute } from '@/routes/owner';

type Props = {
    propertyCode: string;
    propertyName: string;
    statements: App.Data.OwnerStatements.OwnerStatementItemData[];
    forecast: App.Data.OwnerStatements.OwnerForecastMonthData[] | null;
    currency: App.Data.Property.CurrencyData | null;
};

export default function OwnerStatements({
    propertyCode,
    propertyName,
    statements,
    forecast,
    currency,
}: Props) {
    return (
        <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
            <Head title="Statements" />
            <PageHeader title="Statements" description={propertyName} />
            <StatementList
                statements={statements}
                propertyCode={propertyCode}
                currency={currency}
            />
            {forecast !== null && (
                <StatementForecast months={forecast} currency={currency} />
            )}
        </div>
    );
}

OwnerStatements.layout = ({ propertyCode }: Props) => ({
    breadcrumbs: [
        {
            title: 'Statements',
            href: statementsRoute({ property: propertyCode }),
        },
    ],
});
