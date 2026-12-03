import { useEffect, useState } from 'react';
import InputError from '@/components/input-error';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { english } from '@/lib/translations';
import type { Translate } from '@/lib/translations';

export type AddressValue = {
    region: string;
    province: string;
    city: string;
    barangay: string;
    street: string;
    zip: string;
};

export const emptyAddress: AddressValue = {
    region: '',
    province: '',
    city: '',
    barangay: '',
    street: '',
    zip: '',
};

type Place = { code: string; name: string; level: 'r' | 'p' | 'c' | 'b' };

// The lists never change, so each is fetched once per page load and reused.
const cache = new Map<string, Promise<Place[]>>();

function loadPlaces(url: string): Promise<Place[]> {
    const known = cache.get(url);

    if (known) {
        return known;
    }

    const request = fetch(url, {
        headers: {
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
        },
        credentials: 'same-origin',
    })
        .then((response) =>
            response.ok ? (response.json() as Promise<Place[]>) : [],
        )
        .catch(() => {
            cache.delete(url);

            return [] as Place[];
        });

    cache.set(url, request);

    return request;
}

/**
 * An address as people read it ("Purok 3, Barangay 22, City of Cagayan De Oro, ..."), from the
 * same lists the picker loads (already cached when the form was filled in). Empty when nothing
 * was picked.
 */
export async function describeAddress(value: AddressValue): Promise<string> {
    const lists = await Promise.all([
        value.region ? loadPlaces('/psgc/regions') : [],
        value.region ? loadPlaces(`/psgc/${value.region}/children`) : [],
        value.province ? loadPlaces(`/psgc/${value.province}/children`) : [],
        value.city && value.barangay
            ? loadPlaces(`/psgc/${value.city}/children`)
            : [],
    ]);
    const names = new Map(
        lists.flat().map((place) => [place.code, place.name]),
    );

    return [
        value.street.trim(),
        names.get(value.barangay) ?? '',
        names.get(value.city) ?? '',
        names.get(value.province) ?? '',
        names.get(value.region) ?? '',
    ]
        .filter(Boolean)
        .join(', ');
}

function usePlaces(url: string | null): { places: Place[]; loading: boolean } {
    const [state, setState] = useState<{ url: string | null; places: Place[] }>(
        { url: null, places: [] },
    );

    useEffect(() => {
        if (!url) {
            return;
        }

        let cancelled = false;

        loadPlaces(url).then((places) => {
            if (!cancelled) {
                setState({ url, places });
            }
        });

        return () => {
            cancelled = true;
        };
    }, [url]);

    const ready = url !== null && state.url === url;

    return {
        places: ready ? state.places : [],
        loading: url !== null && !ready,
    };
}

const DIRECT = '__direct__';

function PlaceSelect({
    id,
    label,
    value,
    places,
    loading,
    disabled,
    placeholder,
    loadingText,
    onChange,
    extra,
}: {
    id: string;
    label: string;
    value: string;
    places: Place[];
    loading: boolean;
    disabled?: boolean;
    placeholder: string;
    loadingText: string;
    onChange: (code: string) => void;
    extra?: { value: string; label: string };
}) {
    return (
        <div className="grid min-w-0 gap-1.5">
            <Label htmlFor={id}>{label}</Label>
            <Select
                value={value}
                onValueChange={onChange}
                disabled={disabled || loading}
            >
                <SelectTrigger id={id} className="w-full overflow-hidden">
                    <SelectValue
                        placeholder={loading ? loadingText : placeholder}
                    />
                </SelectTrigger>
                <SelectContent className="max-h-72">
                    {extra && (
                        <SelectItem value={extra.value}>
                            {extra.label}
                        </SelectItem>
                    )}
                    {places.map((place) => (
                        <SelectItem key={place.code} value={place.code}>
                            {place.name}
                        </SelectItem>
                    ))}
                </SelectContent>
            </Select>
        </div>
    );
}

/**
 * Region > province > city or municipality > barangay, then street and zip,
 * picked from the PSA's PSGC lists instead of typed. Lists load level by level
 * as the choices above them are made. Regions with no provinces (Metro Manila)
 * skip the province step, and independent cities that sit under no province
 * are offered as their own choice.
 */
export function AddressPicker({
    idPrefix,
    value,
    onChange,
    error,
    showBarangay = true,
    showStreetAndZip = true,
    streetLabel,
    t = english,
}: {
    idPrefix: string;
    value: AddressValue;
    onChange: (next: AddressValue) => void;
    error?: string;
    showBarangay?: boolean;
    showStreetAndZip?: boolean;
    streetLabel?: string;
    /** Staff pages leave this out and stay in English. */
    t?: Translate;
}) {
    const regions = usePlaces('/psgc/regions');
    const underRegion = usePlaces(
        value.region ? `/psgc/${value.region}/children` : null,
    );
    const underProvince = usePlaces(
        value.province ? `/psgc/${value.province}/children` : null,
    );
    const barangays = usePlaces(
        showBarangay && value.city ? `/psgc/${value.city}/children` : null,
    );

    const provinces = underRegion.places.filter((place) => place.level === 'p');
    const directCities = underRegion.places.filter(
        (place) => place.level === 'c',
    );
    const hasProvinces = provinces.length > 0;
    const [direct, setDirect] = useState(
        value.province === '' && value.city !== '',
    );

    const cities = value.province
        ? underProvince.places.filter((place) => place.level === 'c')
        : hasProvinces && !direct
          ? []
          : directCities;
    const provinceValue = value.province || (direct ? DIRECT : '');

    const pickRegion = (region: string) => {
        setDirect(false);
        onChange({ ...value, region, province: '', city: '', barangay: '' });
    };

    const pickProvince = (province: string) => {
        if (province === DIRECT) {
            setDirect(true);
            onChange({ ...value, province: '', city: '', barangay: '' });

            return;
        }

        setDirect(false);
        onChange({ ...value, province, city: '', barangay: '' });
    };

    const pickCity = (city: string) =>
        onChange({ ...value, city, barangay: '' });

    return (
        <div className="space-y-3">
            <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-[1.4fr_1fr_1.3fr_1fr]">
                <PlaceSelect
                    id={`${idPrefix}-region`}
                    label={t('address.region')}
                    value={value.region}
                    places={regions.places}
                    loading={regions.loading}
                    placeholder={t('address.selectRegion')}
                    loadingText={t('address.loading')}
                    onChange={pickRegion}
                />
                {hasProvinces || underRegion.loading ? (
                    <PlaceSelect
                        id={`${idPrefix}-province`}
                        label={t('address.province')}
                        value={provinceValue}
                        places={provinces}
                        loading={underRegion.loading}
                        disabled={!value.region}
                        placeholder={t('address.selectProvince')}
                        loadingText={t('address.loading')}
                        onChange={pickProvince}
                        extra={
                            directCities.length > 0
                                ? {
                                      value: DIRECT,
                                      label: t('address.noProvince'),
                                  }
                                : undefined
                        }
                    />
                ) : (
                    <div className="grid min-w-0 gap-1.5">
                        <Label htmlFor={`${idPrefix}-province`}>
                            {t('address.province')}
                        </Label>
                        <Input
                            id={`${idPrefix}-province`}
                            value={
                                value.region ? t('address.notApplicable') : ''
                            }
                            placeholder={t('address.regionFirst')}
                            disabled
                            readOnly
                        />
                    </div>
                )}
                <PlaceSelect
                    id={`${idPrefix}-city`}
                    label={t('address.city')}
                    value={value.city}
                    places={cities}
                    loading={
                        value.province
                            ? underProvince.loading
                            : underRegion.loading && !!value.region
                    }
                    disabled={
                        !value.region ||
                        (hasProvinces && !direct && !value.province)
                    }
                    placeholder={t('address.selectCity')}
                    loadingText={t('address.loading')}
                    onChange={pickCity}
                />
                {showBarangay && (
                    <PlaceSelect
                        id={`${idPrefix}-barangay`}
                        label={t('address.barangay')}
                        value={value.barangay}
                        places={barangays.places}
                        loading={barangays.loading}
                        disabled={!value.city}
                        placeholder={t('address.selectBarangay')}
                        loadingText={t('address.loading')}
                        onChange={(barangay) =>
                            onChange({ ...value, barangay })
                        }
                    />
                )}
            </div>

            {showStreetAndZip && (
                <div className="grid gap-3 sm:grid-cols-[1fr_8rem]">
                    <div className="grid min-w-0 gap-1.5">
                        <Label htmlFor={`${idPrefix}-street`}>
                            {streetLabel ?? t('address.street')}
                        </Label>
                        <Input
                            id={`${idPrefix}-street`}
                            value={value.street}
                            onChange={(e) =>
                                onChange({ ...value, street: e.target.value })
                            }
                            maxLength={150}
                        />
                    </div>
                    <div className="grid min-w-0 gap-1.5">
                        <Label htmlFor={`${idPrefix}-zip`}>
                            {t('address.zip')}
                        </Label>
                        <Input
                            id={`${idPrefix}-zip`}
                            value={value.zip}
                            inputMode="numeric"
                            maxLength={4}
                            // The server wants all four digits; the browser can say so before saving.
                            pattern="[0-9]{4}"
                            title={t('address.zipHint')}
                            placeholder="9000"
                            onChange={(e) =>
                                onChange({
                                    ...value,
                                    zip: e.target.value
                                        .replace(/\D/g, '')
                                        .slice(0, 4),
                                })
                            }
                        />
                    </div>
                </div>
            )}

            <InputError message={error} />
        </div>
    );
}
