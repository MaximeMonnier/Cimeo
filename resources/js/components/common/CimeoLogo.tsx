interface CimeoLogoProps {
    size?: number;
    showSubtitle?: boolean;
    className?: string;
}

export default function CimeoLogo({ size = 1, showSubtitle = true, className }: CimeoLogoProps) {
    const s = size;

    return (
        <div
            className={className}
            style={{ display: 'flex', alignItems: 'center', gap: `${14 * s}px` }}
        >
            {/* Double losange SVG */}
            <svg width={46 * s} height={46 * s} viewBox="0 0 46 46" fill="none" aria-hidden="true">
                {/* Losange gauche */}
                <polygon
                    points="16,5 27,23 16,41 5,23"
                    fill="var(--primary)"
                    opacity="0.9"
                />
                {/* Losange droit décalé */}
                <polygon
                    points="30,5 41,23 30,41 19,23"
                    fill="var(--primary)"
                    opacity="0.35"
                />
                {/* Zone de chevauchement */}
                <polygon
                    points="19,23 27,23 23,30 19,23"
                    fill="var(--primary)"
                    opacity="0.6"
                />
            </svg>

            {/* Wordmark */}
            <div style={{ display: 'flex', flexDirection: 'column', lineHeight: 1 }}>
                <span
                    style={{
                        fontFamily: "'Trebuchet MS', 'Gill Sans', sans-serif",
                        fontSize: `${22 * s}px`,
                        fontWeight: '700',
                        color: 'var(--foreground)',
                        letterSpacing: '-0.3px',
                    }}
                >
                    CIMEO
                </span>
                {showSubtitle && (
                    <span
                        style={{
                            fontFamily: "'Trebuchet MS', sans-serif",
                            fontSize: `${8.5 * s}px`,
                            fontWeight: '400',
                            color: 'var(--muted-foreground)',
                            letterSpacing: '2px',
                            textTransform: 'uppercase',
                            marginTop: '1px',
                        }}
                    >
                        M&A Platform
                    </span>
                )}
            </div>
        </div>
    );
}
