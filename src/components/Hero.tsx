import { useCallback, useEffect, useState } from 'react';

export type HeroSlide = {
	id: string;
	title: string;
	subtitle: string;
	ctaLabel: string;
	imageSrc: string;
	imageAlt?: string;
};

export type HeroProps = {
	slides?: HeroSlide[];
	activeIndex?: number;
	defaultActiveIndex?: number;
	onActiveIndexChange?: (index: number) => void;
	onBookNow?: (slide: HeroSlide, index: number) => void;
	className?: string;
};

const DEFAULT_SLIDES: HeroSlide[] = [
	{
		id: 'pest-1',
		title: 'Destroy all',
		subtitle: 'Your uninvited guests at Home',
		ctaLabel: 'Book Now',
		imageSrc: '',
		imageAlt: 'Technician providing pest control at home',
	},
	{
		id: 'pest-2',
		title: 'Destroy all',
		subtitle: 'Your uninvited guests at Home',
		ctaLabel: 'Book Now',
		imageSrc: '',
		imageAlt: '',
	},
	{
		id: 'pest-3',
		title: 'Destroy all',
		subtitle: 'Your uninvited guests at Home',
		ctaLabel: 'Book Now',
		imageSrc: '',
		imageAlt: '',
	},
];

function cn(...parts: Array<string | false | undefined>): string {
	return parts.filter(Boolean).join(' ');
}

export function Hero({
	slides = DEFAULT_SLIDES,
	activeIndex: activeIndexProp,
	defaultActiveIndex = 1,
	onActiveIndexChange,
	onBookNow,
	className,
}: HeroProps) {
	const slideCount = slides.length;
	const [uncontrolledIndex, setUncontrolledIndex] = useState(() =>
		Math.min(Math.max(defaultActiveIndex, 0), Math.max(slideCount - 1, 0)),
	);

	const isControlled = activeIndexProp !== undefined;
	const activeIndex = isControlled
		? Math.min(Math.max(activeIndexProp, 0), Math.max(slideCount - 1, 0))
		: uncontrolledIndex;

	useEffect(() => {
		if (!isControlled) {
			setUncontrolledIndex((prev) =>
				Math.min(Math.max(prev, 0), Math.max(slideCount - 1, 0)),
			);
		}
	}, [isControlled, slideCount]);

	const setActiveIndex = useCallback(
		(next: number) => {
			const clamped = Math.min(Math.max(next, 0), Math.max(slideCount - 1, 0));
			if (!isControlled) {
				setUncontrolledIndex(clamped);
			}
			onActiveIndexChange?.(clamped);
		},
		[isControlled, onActiveIndexChange, slideCount],
	);

	const activeSlide = slides[activeIndex] ?? slides[0];

	const handleBookNow = useCallback(() => {
		if (!activeSlide) {
			return;
		}
		onBookNow?.(activeSlide, activeIndex);
	}, [activeIndex, activeSlide, onBookNow]);

	if (!activeSlide || slideCount === 0) {
		return null;
	}

	return (
		<section
			className={cn('w-full max-w-[375px] px-5', className)}
			aria-roledescription="carousel"
			aria-label="Promotional offers"
		>
			<div className="relative h-[168px] w-full max-w-[335px] overflow-hidden rounded-[24px] shadow-[0_4px_24px_rgba(0,0,0,0.12)]">
				{activeSlide.imageSrc ? (
					<img
						src={activeSlide.imageSrc}
						alt={activeSlide.imageAlt ?? ''}
						className="absolute inset-0 size-full object-cover object-center"
						loading="lazy"
						decoding="async"
					/>
				) : (
					<div
						className="absolute inset-0 bg-gradient-to-br from-[#1a2a3a] via-[#2d4a5e] to-[#4a6b52]"
						aria-hidden
					/>
				)}
				<div
					className="absolute inset-0 bg-gradient-to-r from-black/70 via-black/35 to-transparent"
					aria-hidden
				/>
				<div className="relative flex h-full flex-col justify-end p-4">
					<h2 className="text-[22px] font-bold leading-tight tracking-tight text-white">
						{activeSlide.title}
					</h2>
					<p className="mt-1 max-w-[200px] text-sm font-medium leading-snug text-white/90">
						{activeSlide.subtitle}
					</p>
					<button
						type="button"
						onClick={handleBookNow}
						className="mt-3 w-fit min-h-[40px] rounded-2xl bg-white px-5 py-2 text-sm font-semibold text-[#1F1F1F] transition-opacity hover:opacity-95 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#007AFF]"
					>
						{activeSlide.ctaLabel}
					</button>
				</div>
			</div>

			{slideCount > 1 && (
				<div
					className="mt-3 flex items-center justify-center gap-2"
					role="tablist"
					aria-label="Carousel slides"
				>
					{slides.map((slide, index) => {
						const selected = index === activeIndex;
						return (
							<button
								key={slide.id}
								type="button"
								role="tab"
								aria-selected={selected}
								aria-label={`Slide ${index + 1} of ${slideCount}`}
								onClick={() => setActiveIndex(index)}
								className={cn(
									'size-2 rounded-full transition-colors',
									selected ? 'bg-[#007AFF]' : 'bg-[#DADADA]',
								)}
							/>
						);
					})}
				</div>
			)}
		</section>
	);
}

export default Hero;