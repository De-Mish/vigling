import { useEffect, useRef, useState } from 'react'
import type { FormEvent } from 'react'

const assetPathPrefix = '/assets'
const art = {
  backdrop: `${assetPathPrefix}/130ff13f542709e5.png`,
  background: `${assetPathPrefix}/9372e9c555177a07.svg`,
  tertiary: `${assetPathPrefix}/1be8db019bea61b2.svg`,
  primary: `${assetPathPrefix}/f395ab170f8d30f9.svg`,
  hide: `${assetPathPrefix}/77ba395b18668010.svg`,
  clear: `${assetPathPrefix}/368a5349ea1fff6b.svg`,
  home: `${assetPathPrefix}/11f093c03875f0e4.svg`,
}

const fields = [
  { name: 'email', label: 'E-mail', type: 'email', autoComplete: 'email' },
  { name: 'mobile', label: 'Mobile Number', type: 'tel', autoComplete: 'tel' },
  { name: 'password', label: 'Password', type: 'password', autoComplete: 'new-password' },
  { name: 'confirmation', label: 'Confirm Password', type: 'password', autoComplete: 'new-password' },
] as const
type FieldName = (typeof fields)[number]['name']
type Values = Record<FieldName, string>
type Errors = Partial<Values>
type Mode = 'signup' | 'login'
const sample: Values = {
  email: 'syalfreelance@gmail.com',
  mobile: '+91 9876543210',
  password: 'RightJoyDemo12',
  confirmation: 'RightJoyDemo12',
}

function Asset({ src, className, fallback }: { src: string; className?: string; fallback?: string }) {
  const [failed, setFailed] = useState(false)
  if (failed) return fallback ? <span aria-hidden="true" className="text-base">{fallback}</span> : null
  return <img alt="" draggable={false} src={src} className={className} onError={() => setFailed(true)} />
}

function Field({
  field, value, error, mode, onChange,
}: {
  field: (typeof fields)[number]
  value: string
  error?: string
  mode: Mode
  onChange: (value: string) => void
}) {
  const input = useRef<HTMLInputElement>(null)
  const [revealed, setRevealed] = useState(false)
  const secret = field.type === 'password'
  const hasAction = secret || (field.name === 'email' && value !== '')

  return (
    <div>
      <label htmlFor={field.name} className="block h-[22px] text-base leading-[22px] text-[#bfbfbf]">
        {field.label}
      </label>
      <div className="relative mt-1">
        <input
          ref={input}
          id={field.name}
          name={field.name}
          type={secret && revealed ? 'text' : field.type}
          autoComplete={mode === 'login' && secret ? 'current-password' : field.autoComplete}
          autoCapitalize="none"
          spellCheck={false}
          required
          aria-invalid={error ? true : undefined}
          aria-describedby={error ? `${field.name}-error` : undefined}
          value={value}
          onChange={(event) => onChange(event.target.value)}
          className={`peer block h-[30px] w-full rounded-sm bg-transparent font-display text-[20px] leading-[26px] caret-joy-ink ${hasAction ? 'pr-10' : ''} ${secret && !revealed ? 'text-transparent focus:text-joy-ink' : ''}`}
        />
        {secret && !revealed && (
          <span aria-hidden="true" className="pointer-events-none absolute inset-y-0 left-0 right-10 flex items-center overflow-hidden whitespace-nowrap font-display text-[20px] leading-[26px] peer-focus:invisible">
            {'•'.repeat(value.length)}
          </span>
        )}
        {hasAction && (
          <button
            type="button"
            aria-label={secret ? `${revealed ? 'Hide' : 'Show'} ${field.label.toLowerCase()}` : 'Clear e-mail'}
            aria-controls={field.name}
            className="absolute -right-0.5 top-1/2 grid size-11 -translate-y-1/2 cursor-pointer place-items-center rounded-md text-[#626262] hover:bg-black/5"
            onClick={() => {
              if (secret) setRevealed(!revealed)
              else {
                onChange('')
                input.current?.focus()
              }
            }}
          >
            {secret ? revealed ? (
              <svg aria-hidden="true" width="20" height="17" viewBox="0 0 20 17" fill="none" stroke="currentColor" strokeWidth="1.4">
                <path d="M1 8.5s3-5.5 9-5.5 9 5.5 9 5.5S16 14 10 14 1 8.5 1 8.5Z" />
                <circle cx="10" cy="8.5" r="2.5" />
              </svg>
            ) : <Asset src={art.hide} fallback="◉" /> : <Asset src={art.clear} fallback="×" />}
          </button>
        )}
      </div>
      {error && <p id={`${field.name}-error`} role="alert" className="mt-2 text-sm text-[#a12727]">{error}</p>}
    </div>
  )
}

function Action({ children, onClick }: { children: string; onClick?: () => void }) {
  const secondary = Boolean(onClick)
  return (
    <button
      type={secondary ? 'button' : 'submit'}
      onClick={onClick}
      className={`relative isolate grid h-[58px] w-full cursor-pointer place-items-center overflow-hidden rounded-[16px] text-base leading-[22px] ${secondary ? 'text-joy-blue hover:bg-blue-50' : 'bg-joy-blue text-white hover:brightness-95'}`}
    >
      <Asset key={String(secondary)} src={secondary ? art.tertiary : art.primary} className="pointer-events-none absolute -z-10 max-w-none" />
      {children}
    </button>
  )
}

export default function App() {
  const [mode, setMode] = useState<Mode>('signup')
  const [values, setValues] = useState<Values>(sample)
  const [loginPassword, setLoginPassword] = useState('')
  const [errors, setErrors] = useState<Errors>({})
  const [submitted, setSubmitted] = useState(false)
  const heading = useRef<HTMLHeadingElement>(null)
  const focusNextHeading = useRef(false)
  const login = mode === 'login'

  useEffect(() => {
    if (focusNextHeading.current) {
      heading.current?.focus()
      focusNextHeading.current = false
    }
  }, [mode, submitted])

  function switchMode(next: Mode) {
    focusNextHeading.current = true
    setErrors({})
    setLoginPassword('')
    setSubmitted(false)
    setMode(next)
  }

  function update(name: FieldName, value: string) {
    if (login && name === 'password') setLoginPassword(value)
    else setValues((current) => ({ ...current, [name]: value }))
    setErrors((current) => ({
      ...current, [name]: undefined,
      ...(name === 'password' ? { confirmation: undefined } : {}),
    }))
  }

  function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    const next: Errors = {}
    const password = login ? loginPassword : values.password
    if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(values.email.trim())) next.email = 'Enter a valid e-mail address.'
    if (!login && (!/^\+?[\d ().-]+$/.test(values.mobile.trim()) || !/^\d{7,15}$/.test(values.mobile.replace(/\D/g, '')))) {
      next.mobile = 'Enter a valid mobile number.'
    }
    if (login ? !password : password.length < 8) next.password = login ? 'Enter your password.' : 'Use at least 8 characters.'
    if (!login && (!values.confirmation || values.confirmation !== password)) {
      next.confirmation = values.confirmation ? 'Passwords do not match.' : 'Confirm your password.'
    }
    setErrors(next)
    const firstError = fields.find((field) => next[field.name])
    if (firstError) {
      const input = event.currentTarget.elements.namedItem(firstError.name)
      if (input instanceof HTMLInputElement) input.focus()
      return
    }
    focusNextHeading.current = true
    setLoginPassword('')
    setValues((current) => ({ ...current, password: '', confirmation: '' }))
    setSubmitted(true)
  }

  return (
    <div className="relative isolate flex min-h-dvh w-full flex-col bg-[#787878] font-body text-joy-ink">
      <div aria-hidden="true" className="pointer-events-none absolute inset-0 -z-10 overflow-hidden">
        <Asset src={art.backdrop} className="absolute inset-0 size-full object-cover object-top" />
        <div className="absolute inset-0 bg-black/60" />
        <div className="absolute inset-x-0 top-0 h-[174px] bg-[#787878]/95" />
        <div className="absolute inset-x-0 top-0 h-[142px] overflow-hidden">
          <Asset src={art.background} className="absolute -top-1 left-1/2 max-w-none -translate-x-1/2 sm:[mask-image:linear-gradient(to_right,transparent,black_12%,black_88%,transparent)]" />
        </div>
      </div>

      <header className="mx-auto w-full max-w-[520px] px-5 pb-[30px] pt-[78px]">
        <div className="flex items-center gap-2.5 text-white">
          <span className="grid size-[34px] place-items-center rounded-[6px] bg-white text-joy-blue">
            <Asset src={art.home} className="translate-y-[0.47px]" fallback="⌂" />
          </span>
          <span className="font-display text-[20px] leading-[26px]">RightJoy</span>
        </div>
      </header>

      <main className="flex-1 rounded-t-[32px] bg-white px-5 pb-[46px] pt-[60px]">
        <div className="mx-auto w-full max-w-[480px]">
          <h1 ref={heading} tabIndex={-1} className="font-display text-[24px] leading-[26px]">
            {submitted ? (login ? 'Log in preview complete' : 'Sign up preview complete') : (login ? 'Log in' : 'Sign up')}
          </h1>
          {submitted ? (
            <div className="mt-10 grid gap-6">
              <p className="break-words text-base leading-6">
                {login ? 'The log in form was validated' : 'The sign up form was validated'} for {values.email.trim()}.
                {' '}This is a preview: no account was {login ? 'signed in' : 'created'} and no information was sent.
              </p>
              <Action onClick={() => switchMode(login ? 'login' : 'signup')}>Back to form</Action>
            </div>
          ) : (
            <form noValidate onSubmit={submit} className="mt-10">
              <div key={mode} className="grid gap-[30px]">
                {fields.filter(({ name }) => !login || name === 'email' || name === 'password').map((field) => (
                  <Field
                    key={field.name}
                    field={field}
                    value={login && field.name === 'password' ? loginPassword : values[field.name]}
                    error={errors[field.name]}
                    mode={mode}
                    onChange={(value) => update(field.name, value)}
                  />
                ))}
              </div>
              <div className="mt-[60px] grid gap-2">
                <Action>{login ? 'Log In' : 'Sign Up'}</Action>
                <Action onClick={() => switchMode(login ? 'signup' : 'login')}>{login ? 'Sign Up' : 'Log In'}</Action>
              </div>
            </form>
          )}
        </div>
      </main>
    </div>
  )
}
