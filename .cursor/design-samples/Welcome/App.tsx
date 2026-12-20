import { useRef, useState } from 'react'
import type { FormEvent } from 'react'

const assetPathPrefix = '/assets'
const actions = [
  { label: 'Log In', asset: 'bf846adab8f5eae4.svg', fill: 'bg-[#007aff]', node: '1763:15', text: '1763:17' },
  { label: 'Sign Up', asset: '19f65348bf2d5dd6.svg', fill: 'bg-[#666]', node: '1763:12', text: '1763:14' },
] as const
type Mode = (typeof actions)[number]['label']

function WelcomeAction({ action, onSelect }: { action: (typeof actions)[number]; onSelect: (mode: Mode) => void }) {
  const [assetFailed, setAssetFailed] = useState(false)

  return (
    <button
      type="button"
      data-node-id={action.node}
      aria-haspopup="dialog"
      onClick={() => onSelect(action.label)}
      className={`relative isolate grid h-[58px] w-[158px] cursor-pointer place-items-center rounded-2xl font-ui text-[16px] leading-[22px] focus-visible:outline-white ${assetFailed ? action.fill : ''}`}
    >
      <img
        src={`${assetPathPrefix}/${action.asset}`}
        alt=""
        width={158}
        height={58}
        className="pointer-events-none absolute inset-0 -z-10 max-w-none"
        hidden={assetFailed}
        onError={() => setAssetFailed(true)}
      />
      <span data-node-id={action.text}>{action.label}</span>
    </button>
  )
}

const fieldClass = 'min-h-11 w-full rounded-xl border border-slate-500 px-3 text-base outline-offset-2'
const primaryClass = 'min-h-11 w-full cursor-pointer rounded-xl bg-[#005fc7] px-4 text-white hover:bg-[#004eab] focus-visible:outline-[#005fc7]'

export default function App() {
  const dialog = useRef<HTMLDialogElement>(null)
  const trigger = useRef<HTMLElement | null>(null)
  const [mode, setMode] = useState<Mode>('Log In')
  const [complete, setComplete] = useState(false)
  const isSignup = mode === 'Sign Up'

  function openAuth(next: Mode) {
    trigger.current = document.activeElement instanceof HTMLElement ? document.activeElement : null
    setMode(next)
    setComplete(false)
    dialog.current?.showModal()
  }

  function submitDemo(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    event.currentTarget.reset()
    setComplete(true)
    dialog.current?.focus()
  }

  return (
    <main
      data-node-id="1763:7"
      className="flex min-h-dvh w-full flex-col justify-end bg-[#787878] bg-[linear-gradient(to_top,#0008_-1.623%,transparent_85.091%)] bg-size-[100%_456px] bg-bottom bg-no-repeat px-5 pb-[clamp(40px,12.315dvh,100px)] pt-10 text-white min-[360px]:max-[374px]:px-4"
    >
      <section aria-labelledby="welcome-title" className="mx-auto w-full max-w-[640px]">
        <div data-node-id="1763:19" className="flex items-center gap-2.5">
          <div className="relative size-[34px] shrink-0 rounded-[6px] bg-white">
            <span aria-hidden="true" className="absolute inset-0 grid place-items-center text-xl leading-none text-[#007aff]">⌂</span>
            <img
              src={`${assetPathPrefix}/11f093c03875f0e4.svg`}
              alt=""
              width={25.5}
              height={25.5}
              className="absolute top-[4.72px] left-[4.25px] bg-white"
              onError={(event) => { event.currentTarget.hidden = true }}
            />
          </div>
          <span data-node-id="1763:20" className="font-display text-[20px] leading-[26px]">RightJoy</span>
        </div>
        <h1 id="welcome-title" data-node-id="1763:18" className="mt-[26px] max-w-[324px] font-display text-[30px] leading-[36px] sm:max-w-none">
          All services on your fingertips.
        </h1>
        <div className="mt-[clamp(32px,7.39dvh,60px)] flex flex-wrap gap-3 min-[375px]:gap-[19px]">
          {actions.map((action) => <WelcomeAction key={action.label} action={action} onSelect={openAuth} />)}
        </div>
      </section>

      <dialog
        ref={dialog}
        tabIndex={-1}
        aria-labelledby="auth-title"
        aria-describedby="auth-description"
        onClose={() => trigger.current?.focus()}
        onClick={(event) => { if (event.target === event.currentTarget) event.currentTarget.close() }}
        className="m-auto max-h-[calc(100dvh-2rem)] w-[calc(100%-2rem)] max-w-[420px] rounded-3xl bg-white text-slate-900 shadow-2xl backdrop:bg-black/60"
      >
        <div className="relative p-6 sm:p-8">
          <button
            type="button"
            aria-label="Close dialog"
            onClick={() => dialog.current?.close()}
            className="absolute top-3 right-3 grid size-11 cursor-pointer place-items-center rounded-full text-2xl hover:bg-slate-100"
          >
            <span aria-hidden="true">×</span>
          </button>
          <h2 id="auth-title" className="pr-10 font-display text-2xl">
            {complete ? 'Demo complete' : mode}
          </h2>
          <p id="auth-description" className="mt-2 text-sm leading-6 text-slate-700" aria-live="polite">
            {complete
              ? `${mode} form submitted. No account was created or signed in, and your details were not saved.`
              : 'This is a demo. Use sample details only; nothing is sent or saved.'}
          </p>
          {complete ? (
            <button type="button" onClick={() => dialog.current?.close()} className={`${primaryClass} mt-6`}>
              Back to welcome
            </button>
          ) : (
            <>
              <form key={mode} onSubmit={submitDemo} className="mt-5 grid gap-4">
                {isSignup && (
                  <label className="grid gap-1.5 text-sm font-medium">
                    Name
                    <input className={fieldClass} name="name" autoComplete="off" required />
                  </label>
                )}
                <label className="grid gap-1.5 text-sm font-medium">
                  Email address
                  <input className={fieldClass} name="email" type="email" autoComplete="off" required />
                </label>
                <label className="grid gap-1.5 text-sm font-medium">
                  Password
                  <input className={fieldClass} name="password" type="password" autoComplete="new-password" required minLength={isSignup ? 8 : undefined} />
                  {isSignup && <span className="font-normal text-slate-700">Use at least 8 characters.</span>}
                </label>
                <button type="submit" className={primaryClass}>{mode}</button>
              </form>
              <div className="mt-3 flex flex-wrap items-center gap-x-2 text-sm text-slate-700">
                <span>{isSignup ? 'Already have an account?' : 'New to RightJoy?'}</span>
                <button
                  type="button"
                  onClick={() => setMode(isSignup ? 'Log In' : 'Sign Up')}
                  className="min-h-11 cursor-pointer rounded-sm font-semibold text-[#005fc7] underline underline-offset-4"
                >
                  {isSignup ? 'Log In' : 'Sign Up'}
                </button>
              </div>
            </>
          )}
        </div>
      </dialog>
    </main>
  )
}
