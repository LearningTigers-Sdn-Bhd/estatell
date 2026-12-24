import { useHttp } from '@inertiajs/react';
import { CircleX } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Field, FieldDescription, FieldLabel } from '@/components/ui/field';
import {
    Select,
    SelectContent,
    SelectGroup,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Spinner } from '@/components/ui/spinner';
import { contracts as contractsRoute } from '@/routes/admin/properties/channels';

type Contract = App.Data.Channels.ChannelContractData;
type Login = { user: string; password: string };
type ContractsResult = { ok: boolean; message: string; contracts: Contract[] };

const keyOf = (contract: Contract) =>
    `${contract.hotelCode}|${contract.contractSequence}|${contract.incomingOfficeCode}`;

/**
 * The contract step of the Connect form, for an OTA that connects by contract. It reads the contracts the typed login
 * can use, and the admin picks one. A login with a single contract picks it. Give it a `key` from the login, so a
 * changed login starts over.
 */
export function ContractField({
    property,
    otaChannelId,
    otaName,
    login,
    onChange,
}: {
    property: string;
    otaChannelId: number;
    otaName: string;
    login: Login;
    onChange: (contract: Contract | null) => void;
}) {
    const read = useHttp<{ settings: Login }, ContractsResult>(
        contractsRoute({ property, otaChannel: otaChannelId }),
        { settings: login },
    );
    const [contracts, setContracts] = useState<Contract[]>([]);
    const [picked, setPicked] = useState<string | null>(null);
    const [problem, setProblem] = useState<string | null>(null);
    // A changed login remounts this field. The answer for the old login must not fill in a contract for the new one.
    const mounted = useRef(true);

    useEffect(() => {
        mounted.current = true;

        return () => {
            mounted.current = false;
        };
    }, []);

    const items = contracts.map((contract) => ({
        value: keyOf(contract),
        label: `${contract.hotelName} (${contract.hotelCode}) · ${contract.contractName}`,
    }));

    const pick = (contract: Contract | null) => {
        setPicked(contract ? keyOf(contract) : null);
        onChange(contract);
    };

    const readContracts = () => {
        setProblem(null);
        setContracts([]);
        pick(null);
        read.transform(() => ({ settings: login }));
        read.submit()
            .then((response) => {
                if (!mounted.current) {
                    return;
                }

                if (!response.ok) {
                    setProblem(response.message);

                    return;
                }

                setContracts(response.contracts);

                if (response.contracts.length === 1) {
                    pick(response.contracts[0]);
                }
            })
            .catch(() =>
                setProblem('The contracts could not be read. Try again.'),
            );
    };

    return (
        <div className="flex flex-col items-start gap-3">
            <Button
                type="button"
                variant="outline"
                disabled={
                    read.processing ||
                    login.user.trim() === '' ||
                    login.password.trim() === ''
                }
                focusableWhenDisabled
                onClick={readContracts}
            >
                {read.processing && <Spinner data-icon="inline-start" />}
                Get contracts
            </Button>
            {problem && (
                <Alert variant="destructive">
                    <CircleX />
                    <AlertDescription>{problem}</AlertDescription>
                </Alert>
            )}
            <Field data-disabled={contracts.length === 0}>
                <FieldLabel htmlFor="connect-contract">
                    Contract
                    <span aria-hidden className="text-destructive">
                        *
                    </span>
                </FieldLabel>
                <Select
                    items={items}
                    value={picked}
                    disabled={contracts.length === 0}
                    onValueChange={(next) =>
                        pick(
                            contracts.find(
                                (contract) => keyOf(contract) === next,
                            ) ?? null,
                        )
                    }
                >
                    <SelectTrigger id="connect-contract" className="w-full">
                        <SelectValue placeholder="Choose a contract" />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectGroup>
                            {items.map((item) => (
                                <SelectItem key={item.value} value={item.value}>
                                    {item.label}
                                </SelectItem>
                            ))}
                        </SelectGroup>
                    </SelectContent>
                </Select>
                <FieldDescription>
                    {contracts.length === 0
                        ? `Get the contracts first. They come from ${otaName}.`
                        : 'One contract can be connected per property.'}
                </FieldDescription>
            </Field>
        </div>
    );
}
