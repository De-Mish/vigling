import { useRef, useState, type FormEvent, type ReactNode } from 'react'

const assetPathPrefix = '/assets'
const assets = {
  photo: `${assetPathPrefix}/130ff13f542709e5.png`,
  backdrop: `${assetPathPrefix}/9372e9c555177a07.svg`,
  tertiary: `${assetPathPrefix}/1be8db019bea61b2.svg`,
  primary: `${assetPathPrefix}/f395ab170f8d30f9.svg`,
  hide: `${assetPathPrefix}/77ba395b18668010.svg`,
  clear: `${assetPathPrefix}/368a5349ea1fff6b.svg`,
  home: `${assetPathPrefix}/11f093c03875f0e4.svg`,
}

const demoEmail = 'akshaysyal@gmail.com'
const demoPassword = 'RightJoyDemo24'
const actionClass = 'grid min-h-[58px] w-full cursor-pointer place-items-center rounded-2xl text-base leading-[22px]'
const titles = { login: 'Log In', signup: 'Sign Up', reset: 'Forgot password?', done: 'RightJoy' }
type View = keyof typeof titles

function Icon({ src, fallback, className }: { src: string; fallback: ReactNode; className?: string }) {
  const [failed, setFailed] = useState(false)
  return <span aria-hidden="true" className="grid place-items-center">
    {failed ? fallback : <img alt="" src={src} className={className} onError={() => setFailed(true)} />}
  </span>
}

function Tertiary({ children, onClick, className = '' }: { children: ReactNode; onClick: () => void; className?: string }) {
  return <button type="button" onClick={onClick}
    className={`${actionClass} bg-size-[100%_100%] hover:underline ${className}`}
    style={{ backgroundImage: `url("${assets.tertiary}")` }}>{children}</button>
}

export default function App() {
  const [view, setView] = useState<View>('login')
  const [email, setEmail] = useState(demoEmail)
  const [password, setPassword] = useState(demoPassword)
  const [visible, setVisible] = useState(false)
  const [notice, setNotice] = useState('')
  const emailInput = useRef<HTMLInputElement>(null)
  const heading = useRef<HTMLHeadingElement>(null)

  function go(next: View) {
    setView(next)
    setVisible(false)
    if (next !== 'login') setPassword('')
    requestAnimationFrame(() => heading.current?.focus())
  }

  function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    if (view === 'reset') {
      setNotice(`Reset request previewed for ${email.trim()}. No email was sent.`)
    } else if (view === 'signup') {
      setNotice('Sign-up preview complete. No account was created and no details were saved.')
    } else {
      setNotice('You’ve reached the signed-in preview. No credentials were sent or saved.')
    }
    go('done')
  }

  return (
    <main className="relative isolate flex min-h-dvh w-full flex-col overflow-hidden bg-white font-body text-[#1f1f1f]">
      <div aria-hidden="true" className="pointer-events-none absolute inset-x-0 top-0 -z-10 h-[174px] bg-[#797979]">
        <div className="absolute inset-0 bg-cover bg-center" style={{ backgroundImage: `url("${assets.photo}")` }} />
        <div className="absolute inset-0 bg-black/60" />
      </div>
      <div aria-hidden="true" className="pointer-events-none absolute inset-x-0 top-[142px] bottom-0 -z-10 rounded-t-[32px] bg-white" />
      <div aria-hidden="true" className="pointer-events-none absolute -inset-x-1 -top-1 -z-10 h-[820px] bg-size-[100%_820px] bg-no-repeat sm:inset-x-0 sm:bg-size-[100%_820px]"
        style={{ backgroundImage: `url("${assets.backdrop}")` }} />

      <header className="mx-auto flex h-[142px] w-full max-w-[520px] shrink-0 items-start px-5 pt-[78px]">
        <div className="flex items-center gap-2.5 font-display text-xl leading-[26px] text-white">
          <span className="grid size-[34px] place-items-center rounded-md bg-white text-[#007aff]">
            <Icon src={assets.home} fallback="⌂" />
          </span>
          RightJoy
        </div>
      </header>

      <section aria-labelledby="screen-title" className="mx-auto flex w-full max-w-[520px] flex-1 flex-col px-5 pt-[60px] pb-[64px]">
        <h1 ref={heading} tabIndex={-1} id="screen-title" className="font-display text-2xl leading-[26px]">{titles[view]}</h1>

        {view === 'done' ? (
          <div className="mt-10">
            <p role="status" className="break-words text-base leading-6">{notice}</p>
            <Tertiary onClick={() => go('login')} className="mt-8 text-[#005fcb]">Back to Log In</Tertiary>
          </div>
        ) : (
          <>
            <form onSubmit={submit} autoComplete="off" className="mt-10">
              {view !== 'login' && <p className="mb-6 text-sm leading-6 text-[#595959]">
                {view === 'reset' ? 'Preview the reset process. This demo won’t send an email.' : 'Preview sign-up without creating an account.'}
              </p>}
              <div className="relative h-[56px]">
                <label htmlFor="email" className="block text-base leading-[22px] text-[#bfbfbf]">E-mail</label>
                <div className="relative mt-1 flex h-[32px] items-center">
                  <input ref={emailInput} id="email" type="email" required
                    placeholder="you@example.com"
                    value={email} onChange={(event) => setEmail(event.target.value)}
                    className="h-[44px] w-full min-w-0 rounded-sm pr-11 font-display text-xl leading-[26px] placeholder:font-body placeholder:text-base placeholder:text-[#656565]" />
                  {email && <button type="button" aria-label="Clear e-mail"
                    onClick={() => { setEmail(''); emailInput.current?.focus() }}
                    className="absolute right-0 grid size-11 cursor-pointer place-items-center rounded-lg">
                    <Icon src={assets.clear} fallback={<span className="text-[#656565]">×</span>} />
                  </button>}
                </div>
              </div>

              {view !== 'reset' && <div className="relative mt-[30px] h-[56px]">
                <label htmlFor="password" className="block text-base leading-[22px] text-[#bfbfbf]">Password</label>
                <div className="relative mt-1 flex h-[32px] items-center">
                  <input id="password" type={visible ? 'text' : 'password'} required
                    minLength={view === 'signup' ? 8 : undefined}
                    value={password} onChange={(event) => setPassword(event.target.value)}
                    className={`peer h-[44px] w-full min-w-0 rounded-sm pr-11 font-display text-xl leading-[26px] ${!visible && password ? 'text-transparent focus:text-[#1f1f1f]' : ''}`} />
                  {!visible && <span aria-hidden="true" className="pointer-events-none absolute inset-y-0 left-0 right-11 flex items-center overflow-hidden whitespace-nowrap font-display text-xl leading-[26px] peer-focus:invisible">
                    {'•'.repeat(password.length)}
                  </span>}
                  <button type="button" aria-label={visible ? 'Hide password' : 'Show password'} aria-pressed={visible}
                    onClick={() => setVisible(!visible)}
                    className="absolute right-0 grid size-11 cursor-pointer place-items-center rounded-lg">
                    {visible ? (
                      <svg aria-hidden="true" width="20" height="17" viewBox="0 0 20 17" fill="none" stroke="#656565" strokeWidth="1.5">
                        <path d="M1 8.5s3-5.5 9-5.5 9 5.5 9 5.5-3 5.5-9 5.5-9-5.5-9-5.5Z" />
                        <circle cx="10" cy="8.5" r="2.5" />
                      </svg>
                    ) : <Icon src={assets.hide} fallback={<span className="text-sm text-[#656565]">Show</span>} className="translate-y-[.5px]" />}
                  </button>
                </div>
              </div>}

              <button type="submit" className={`${actionClass} mt-[60px] bg-[#007aff] bg-size-[100%_100%] text-white hover:brightness-90 focus-visible:outline-[#003c7c]`}
                style={{ backgroundImage: `url("${assets.primary}")` }}>
                {view === 'reset' ? 'Preview Reset' : titles[view]}
              </button>
            </form>

            {view === 'login' ? <>
              <Tertiary onClick={() => go('reset')} className="mt-2 text-[#808083]">Forgot password?</Tertiary>
              <div className="mt-auto pt-8">
                <Tertiary onClick={() => go('signup')} className="text-[#007aff]">Sign Up</Tertiary>
              </div>
            </> : <Tertiary onClick={() => go('login')} className="mt-2 text-[#005fcb]">Back to Log In</Tertiary>}
          </>
        )}
      </section>
    </main>
  )
}
