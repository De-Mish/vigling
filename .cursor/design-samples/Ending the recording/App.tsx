import { useRef, useState } from 'react'
import type { FormEvent, ReactNode } from 'react'

const assetPathPrefix = '/assets'
const completedImage = `${assetPathPrefix}/7119137093cde648.png`
const orderNumber = '#524587'
const services = [
  { name: 'Apartment', price: 49 },
  { name: 'Waste Pipe Leakage', price: 29 },
]
const ratings = [1, 2, 3, 4, 5]
const surface = 'rounded-[16px] border border-[#eee] px-[15px]'
const iconButton = 'inline-grid size-12 shrink-0 cursor-pointer place-items-center rounded-full bg-[#efefef] text-[#828385] hover:bg-[#e6e6e6]'
const primaryButton = 'min-h-[58px] w-full cursor-pointer rounded-[16px] bg-[#007bfa] px-4 text-center font-medium text-white hover:bg-[#0069d9]'

type IconName = 'back' | 'pin' | 'star' | 'eye' | 'eyeOff' | 'close' | 'next'

function Icon({ name, size = 24 }: { name: IconName; size?: number }) {
  const paths: Record<IconName, ReactNode> = {
    back: <path d="m15 5-7 7 7 7" strokeWidth="2.8" />,
    next: <path d="m9 5 7 7-7 7" />,
    pin: <path fill="currentColor" stroke="none" d="M12 1a8 8 0 0 0-8 8c0 4.8 6.2 12.4 7.3 13.7a.9.9 0 0 0 1.4 0C13.8 21.4 20 13.8 20 9a8 8 0 0 0-8-8Zm0 11a3.3 3.3 0 1 1 0-6.6 3.3 3.3 0 0 1 0 6.6Z" />,
    star: <path fill="currentColor" stroke="currentColor" strokeWidth="1.3" d="m12 1.5 3.1 6.3 7 .99-5.06 4.94 1.2 6.97L12 17.4l-6.24 3.3 1.2-6.97L1.9 8.79l7-.99L12 1.5Z" />,
    eye: <><path d="M2 12s3.6-6.5 10-6.5S22 12 22 12s-3.6 6.5-10 6.5S2 12 2 12Z" /><circle cx="12" cy="12" r="3" /></>,
    eyeOff: <><path d="M4.2 15.2A16 16 0 0 1 2 12s3.6-6.5 10-6.5a9.7 9.7 0 0 1 4.2 1M8 17.6a9.8 9.8 0 0 0 4 .9c6.4 0 10-6.5 10-6.5a15 15 0 0 0-2.8-3.4M3 21 21 3" /><path d="M9 12a3 3 0 0 1 3-3m0 6a3 3 0 0 0 3-3" /></>,
    close: <path d="m6 6 12 12M18 6 6 18" />,
  }

  return <svg aria-hidden="true" width={size} height={size} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round">{paths[name]}</svg>
}

function Status() {
  return <span className="rounded-[11px] bg-[#f4d7fb] px-3 py-[4px] text-xs font-medium leading-[18px] text-[#9d00c1]">Completed</span>
}

function TechnicianAvatar() {
  const [failed, setFailed] = useState(false)
  return (
    <span className="relative grid size-[30px] shrink-0 place-items-center overflow-hidden rounded-full bg-[#eee] text-xs font-semibold" title="Levi Ray">
      LR
      {!failed && (
        <img alt="" src={completedImage} onError={() => setFailed(true)} className="pointer-events-none absolute top-[-432px] left-[-309px] h-[1130px] w-[375px] max-w-none" />
      )}
    </span>
  )
}

function Rating({ value, onChange, name }: { value: number; onChange: (value: number) => void; name: string }) {
  const [hover, setHover] = useState<number | null>(null)
  return (
    <fieldset className="min-w-0">
      <legend className="text-sm font-medium">Your Rating</legend>
      <div className="mt-1 flex flex-wrap items-center justify-between gap-x-2">
        <div className="-ml-2.5 flex" onMouseLeave={() => setHover(null)}>
          {ratings.map((stars) => (
            <label key={stars} onMouseEnter={() => setHover(stars)} className={`grid size-11 cursor-pointer place-items-center rounded-md has-[:focus-visible]:outline-2 has-[:focus-visible]:outline-[#0a70db] ${stars <= (hover ?? value) ? 'text-[#fcca49]' : 'text-[#ededed]'}`}>
              <input type="radio" className="sr-only" name={name} checked={value === stars} onChange={() => onChange(stars)} aria-label={`${stars} ${stars === 1 ? 'star' : 'stars'} out of 5`} />
              <Icon name="star" size={28} />
            </label>
          ))}
        </div>
        <output aria-label="Selected rating" className="rounded-full border border-[#eee] px-4 py-[3px] text-base font-medium leading-[23px]">{value.toFixed(1)}</output>
      </div>
    </fieldset>
  )
}

export default function App() {
  const [view, setView] = useState<'details' | 'orders'>('details')
  const [rating, setRating] = useState(3)
  const [showComment, setShowComment] = useState(false)
  const [feedback, setFeedback] = useState<{ rating: number; comment: string } | null>(null)
  const [draftRating, setDraftRating] = useState(3)
  const [draftComment, setDraftComment] = useState('')
  const feedbackDialog = useRef<HTMLDialogElement>(null)
  const feedbackTrigger = useRef<HTMLButtonElement>(null)
  const headerTitle = useRef<HTMLHeadingElement>(null)
  const subtotal = 156
  const tax = 12

  function navigate(next: 'details' | 'orders') {
    setView(next)
    requestAnimationFrame(() => {
      headerTitle.current?.scrollIntoView({ block: 'start' })
      headerTitle.current?.focus({ preventScroll: true })
    })
  }

  function openFeedback() {
    setDraftRating(rating)
    setDraftComment(feedback?.comment ?? '')
    feedbackDialog.current?.showModal()
  }

  function saveFeedback(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    setRating(draftRating)
    setFeedback({ rating: draftRating, comment: draftComment.trim() })
    feedbackDialog.current?.close()
  }

  return (
    <div className="min-h-dvh bg-white min-[640px]:bg-[#f7f7f7] min-[640px]:px-6 min-[640px]:py-8">
      <main className="mx-auto min-h-dvh w-full max-w-[790px] bg-white min-[640px]:min-h-0 min-[640px]:overflow-hidden min-[640px]:rounded-[28px] min-[640px]:shadow-[0_4px_48px_#0000000d]">
        <header className="flex min-h-[84px] items-center gap-5 border-b-[6px] border-[#efefef] px-5 min-[640px]:px-7">
          {view === 'details' && <button type="button" onClick={() => navigate('orders')} aria-label="Back to orders" className={iconButton}><Icon name="back" size={22} /></button>}
          <h1 ref={headerTitle} tabIndex={-1} className="text-lg font-extrabold tracking-[0.015em]">{view === 'details' ? orderNumber : 'Orders'}</h1>
        </header>

        {view === 'orders' ? (
          <section className="p-5 min-[640px]:p-7" aria-label="Order list">
            <button type="button" onClick={() => navigate('details')} className={`${surface} flex min-h-20 w-full cursor-pointer items-center gap-3 py-3 text-left hover:bg-[#fafafa]`}>
              <span className="min-w-0 flex-1"><span className="block text-sm font-medium text-[#007bfa]">{orderNumber}</span><span className="block font-medium">Tyrone Mitchell</span></span>
              <Status />
              <Icon name="next" size={18} />
            </button>
          </section>
        ) : (
          <div className="min-[700px]:grid min-[700px]:grid-cols-[minmax(0,1fr)_minmax(270px,0.8fr)] min-[700px]:items-start min-[700px]:gap-5 min-[700px]:p-7">
            <div className="px-5 pb-4 min-[700px]:p-0">
              <ul aria-label="Services">
                {services.map(({ name, price }) => (
                  <li key={name} className="flex min-h-[74px] items-center justify-between gap-3 border-b border-[#eee] py-3">
                    <div>
                      <h2 className="text-base font-medium">{name}</h2>
                      <p className="text-[13px] text-[#77797a]">Suited for repair or replacement</p>
                    </div>
                    <span className="shrink-0 text-[17px] font-medium tracking-[0.025em] text-[#239d4d]">$ {price}</span>
                  </li>
                ))}
              </ul>

              <div className="mt-3 grid gap-3">
                <section aria-label="Order information" className={`${surface} py-[13px]`}>
                  <div className="flex items-start justify-between gap-2">
                    <div>
                      <p className="text-[13px] font-medium text-[#007bfa]">{orderNumber}</p>
                      <h2 className="mt-0.5 text-base font-medium">Tyrone Mitchell</h2>
                    </div>
                    <Status />
                  </div>
                  <p className="mt-0.5 text-[13px] font-medium">Right Joy Pvt. Ltd.</p>
                  <p className="mt-0.5 flex items-center text-[13px] text-[#77797a]"><Icon name="pin" size={13} />1534 Single Street, USA</p>
                </section>

                <section aria-label="Technician information" className={`${surface} pt-3 pb-[13px]`}>
                  <div className="flex items-center justify-between gap-2 border-b border-[#eee] pb-3">
                    <div>
                      <h2 className="text-sm font-medium">Levi Ray</h2>
                      <div className="mt-0.5 flex flex-wrap items-center gap-x-2 text-xs text-[#77797a]">
                        <span className="flex items-center gap-1 font-medium text-[#946500]"><span className="text-[#fcca49]"><Icon name="star" size={13} /></span>4.7</span>
                        <span>192 Ratings</span>
                      </div>
                    </div>
                    <TechnicianAvatar />
                  </div>
                  <p className="pt-3 text-center text-xs leading-[18px]">Job Completed at 04:24 PM or Friday, 22 March 21</p>
                </section>

                <section className={`${surface} pt-[13px] pb-2`}>
                  <Rating value={rating} onChange={setRating} name="order-rating" />
                </section>

                <section className={`${surface} pt-[13px] pb-3`}>
                  <h2 className="text-sm font-medium">Vendor Comment</h2>
                  <p className="mt-[17px] text-[15px] text-[#77797a]">Comment from vendor</p>
                  <div className="flex min-h-11 items-center justify-between gap-2">
                    <p id="vendor-comment" className="text-sm" aria-live="polite">
                      {showComment ? 'The repair work is complete.' : <><span aria-hidden="true" className="font-extrabold">----------</span><span className="sr-only">Comment hidden</span></>}
                    </p>
                    <button type="button" aria-label={showComment ? 'Hide vendor comment' : 'Show vendor comment'} aria-controls="vendor-comment" aria-expanded={showComment} onClick={() => setShowComment(!showComment)} className="-mr-3 grid size-11 shrink-0 cursor-pointer place-items-center rounded-full text-[#737577] hover:bg-[#f5f5f5]">
                      <Icon name={showComment ? 'eye' : 'eyeOff'} size={21} />
                    </button>
                  </div>
                </section>
              </div>
            </div>

            <section aria-labelledby="order-summary" className="rounded-t-[34px] px-5 pt-6 pb-6 shadow-[0_-4px_26px_#00000006] min-[700px]:rounded-[20px] min-[700px]:border min-[700px]:border-[#eee] min-[700px]:shadow-none">
              <h2 id="order-summary" className="text-lg font-extrabold">Order Summary</h2>
              <dl className="mt-5 text-base">
                <div className="flex justify-between gap-3"><dt className="text-[#77797a]">Subtotal</dt><dd className="font-medium">${subtotal.toFixed(2)}</dd></div>
                <div className="mt-2.5 flex justify-between gap-3"><dt className="text-[#77797a]">Est. Tax</dt><dd className="font-medium">${tax.toFixed(2)}</dd></div>
                <div className="mt-3.5 flex justify-between gap-3 border-t border-[#eee] pt-4"><dt className="font-medium">Total</dt><dd className="font-extrabold">${subtotal + tax}</dd></div>
              </dl>
              <p className="mt-[17px] text-center text-[13px] leading-[18px] text-[#77797a]">
                We've sent a copy of this bill to your email id<br />
                <a className="relative inline-block text-[#006fe3] underline before:absolute before:inset-y-[-13px] before:inset-x-0" href="mailto:support@rightjoy.com">support@rightjoy.com</a>
              </p>
              <button type="button" ref={feedbackTrigger} onClick={openFeedback} className={`${primaryButton} mt-[17px]`}>{feedback ? 'Edit Feedback' : 'Give Feedback'}</button>
              <div role="status">{feedback && <p className="mt-3 text-center text-sm text-[#286347]">Feedback saved for this session.</p>}</div>
            </section>
          </div>
        )}
      </main>

      <dialog ref={feedbackDialog} onClose={() => feedbackTrigger.current?.focus()} aria-labelledby="feedback-title" className="m-auto max-h-[calc(100dvh-2rem)] w-[calc(100%-2rem)] max-w-[430px] overflow-auto rounded-[24px] bg-white p-5 text-[#202020] shadow-xl backdrop:bg-black/40">
        <form onSubmit={saveFeedback}>
          <div className="flex items-center justify-between gap-3">
            <h2 id="feedback-title" className="text-lg font-extrabold">Give Feedback</h2>
            <button type="button" aria-label="Close feedback" className={iconButton} onClick={() => feedbackDialog.current?.close()}><Icon name="close" size={20} /></button>
          </div>
          <p className="mt-1 text-sm text-[#626568]">Share how the service went for order {orderNumber}. Your feedback stays in this session.</p>
          <div className="mt-5"><Rating value={draftRating} onChange={setDraftRating} name="feedback-rating" /></div>
          <label htmlFor="feedback-comment" className="mt-4 block text-sm font-medium">Comments (optional)</label>
          <textarea id="feedback-comment" rows={4} maxLength={1000} value={draftComment} onChange={(event) => setDraftComment(event.target.value)} className="mt-2 w-full rounded-xl border border-[#b9babc] p-3 text-sm" />
          <button type="submit" className={`${primaryButton} mt-4`}>Save Feedback</button>
        </form>
      </dialog>
    </div>
  )
}
