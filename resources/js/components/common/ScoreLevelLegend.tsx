import {
    cn,
    getLevelLabel,
    getLevelRange,
    LEVEL_HEX,
    SCORE_LEVELS,
} from '@/lib/utils';

interface Props {
    /** `row` : sous une carte · `grid` : dans un bloc de documentation. */
    layout?: 'row' | 'grid';
    className?: string;
}

/**
 * Légende des niveaux de score, bornes comprises.
 *
 * ⚠️ Les plages sont DÉRIVÉES de `LEVEL_THRESHOLDS`, jamais écrites en dur : trois écrans les
 * recopiaient, et deux affichaient encore 60-74 / 40-59 après le passage à 75/65/55 — une carte
 * peignait donc un département en jaune sous une légende qui annonçait autre chose.
 */
export function ScoreLevelLegend({ layout = 'row', className }: Props) {
    return (
        <div
            className={cn(
                'text-sm',
                layout === 'row'
                    ? 'flex flex-wrap items-center justify-center gap-6'
                    : 'grid grid-cols-2 gap-2',
                className,
            )}
        >
            {SCORE_LEVELS.map((level) => (
                <div key={level} className="flex items-center gap-2">
                    <span
                        aria-hidden
                        className="h-3 w-3 shrink-0 rounded-full"
                        style={{ backgroundColor: LEVEL_HEX[level] }}
                    />
                    <span>
                        <strong>{getLevelLabel(level)}</strong> :{' '}
                        {getLevelRange(level)} pts
                    </span>
                </div>
            ))}
        </div>
    );
}
