import { Download, Spline } from 'lucide-react';
import { Facts } from '@/components/facts';
import { Button } from '@/components/ui/button';
import { area, number } from '@/lib/format';
import { t } from '@/lib/i18n';
import type { Campus } from '@/map/types';
import { data } from '@/routes/map';

export function CampusFacts({
    campus,
    onEdit,
}: {
    campus: Campus;
    /** Left out for people who may not change the map. */
    onEdit?: () => void;
}) {
    return (
        <details className="border-y text-sm">
            <summary className="cursor-pointer py-2 font-medium pointer-coarse:py-3">
                {t('campuses.about')}
            </summary>
            <Facts
                rows={[
                    {
                        label: t('campuses.main_units'),
                        value: campus.main_units,
                    },
                    {
                        label: t('campuses.current_use'),
                        value: campus.current_use,
                    },
                    {
                        label: t('campuses.official_area'),
                        value:
                            campus.official_area_ha &&
                            t('map.ha', {
                                area: number(campus.official_area_ha),
                            }),
                    },
                    { label: t('map.area'), value: area(campus.area_m2) },
                    {
                        label: t('campuses.boundary'),
                        value: t(
                            `campuses.boundary_${campus.boundary_confidence}`,
                        ),
                    },
                    {
                        label: t('campuses.source'),
                        value: (
                            <a
                                href={campus.source_url}
                                rel="noreferrer"
                                className="underline underline-offset-4"
                            >
                                {new URL(campus.source_url).hostname}
                            </a>
                        ),
                    },
                ]}
            />
            <div className="space-y-3 border-t py-3">
                <p className="text-muted-foreground">
                    {t('map.download_note')}
                </p>
                <div className="flex flex-wrap gap-2">
                    <Button variant="outline" size="sm" asChild>
                        <a href={data.url()} download>
                            <Download aria-hidden />
                            {t('map.download')}
                        </a>
                    </Button>
                    {onEdit && (
                        <Button variant="outline" size="sm" onClick={onEdit}>
                            <Spline aria-hidden />
                            {t('campuses.edit_shape')}
                        </Button>
                    )}
                </div>
            </div>
        </details>
    );
}
