import { useEffect, useRef, useState } from 'react'
import type { FormEvent, ReactNode } from 'react'

const artwork = '/assets/abd48b5812f6816f.png'
type Crop = [x: number, y: number, width: number, height: number]
type Service = { name: string; detail: string; price: number; art: Crop; rupees?: boolean }
type Tab = 'Home' | 'Search' | 'Booking' | 'Profile'
type IconName = 'pin' | 'bell' | 'search' | 'home' | 'calendar' | 'user' | 'close' | 'back' | 'chevrons'
type Booking = { id: number; service: Service; date: string; time: string; city: string }

const categories: { name: string; art: Crop }[] = [
  { name: 'AC Services', art: [29, 423, 66, 54] },
  { name: 'Cleaning', art: [125, 423, 66, 54] },
  { name: 'Painters', art: [219, 423, 66, 54] },
  { name: 'Electrician', art: [309, 423, 66, 54] },
]
const cleaning: Service[] = [
  { name: 'Bathroom Cleaning', detail: 'Service at Home', price: 49, art: [19, 360, 163, 105] },
  { name: 'Car Cleaning', detail: 'Service at Home', price: 149, art: [190, 360, 163, 105] },
  { name: 'Car Interior Cleaning', detail: 'Service at Home', price: 99, art: [190, 360, 163, 105] },
]
const best: Service[] = [
  { name: 'Salon', detail: 'Free Waxing', price: 69, art: [19, 609, 163, 105] },
  { name: 'Message Therapy', detail: 'Free head massage', price: 79, art: [190, 609, 163, 105] },
  { name: 'Massage at Home', detail: 'Free head massage', price: 89, art: [190, 609, 163, 105] },
]
const packages: Service[] = [
  { name: 'Massage under ₹999', detail: 'Relaxing massage at home', price: 999, art: [20, 1174, 121, 134], rupees: true },
  { name: 'Haircut Offers', detail: 'Haircut and styling', price: 599, art: [150, 1174, 121, 134], rupees: true },
  { name: 'Head to Toe Packages', detail: 'Head-to-toe care', price: 899, art: [279, 1174, 96, 134], rupees: true },
]
const offers: Service[] = [
  { name: 'La Bella Spa', detail: 'Full Body Massage', price: 499, art: [195, 1404, 114, 153], rupees: true },
  { name: 'Nature Spa', detail: 'Full Body Massage', price: 599, art: [190, 609, 163, 105], rupees: true },
]
const pest: Service = { name: 'Pest Control', detail: 'Your uninvited guests at Home', price: 89, art: [155, 181, 200, 160] }
const tradeServices: Service[] = categories.filter(({ name }) => name !== 'Cleaning').map(({ name, art }) => ({
  name, art, detail: 'Service at Home', price: 79,
}))
const allServices = [...cleaning, pest, ...best, ...packages, ...offers, ...tradeServices]
const heroSlides = [
  { title: 'A cleaner home', lines: 'Freshen up your space', service: cleaning[0] },
  { title: 'Destroy all', lines: 'Your uninvited\nguests at Home', service: pest },
  { title: 'Time to unwind', lines: 'Massage at Home', service: best[1] },
]
const groups: Record<string, Service[]> = {
  'Cleaning & pest control': [...cleaning, pest],
  'Our Best Services': best,
  'Next Thing On Your Mind': packages,
  Offers: offers,
  'AC Services': tradeServices.slice(0, 1),
  Cleaning: cleaning,
  Painters: tradeServices.slice(1, 2),
  Electrician: tradeServices.slice(2),
}
const tabs: { name: Tab; icon: IconName }[] = [
  { name: 'Home', icon: 'home' }, { name: 'Search', icon: 'search' },
  { name: 'Booking', icon: 'calendar' }, { name: 'Profile', icon: 'user' },
]
const cities = ['New York City', 'Brooklyn', 'Jersey City', 'Hoboken']
const prices = (service: Service) => `${service.rupees ? '₹' : '$'}${service.price}`
const field = 'min-h-11 rounded-xl border border-[#d9d9d9] bg-white px-3 text-sm text-[#242424]'
const primary = 'inline-flex min-h-11 items-center justify-center rounded-xl bg-action px-4 text-sm font-semibold text-white hover:bg-[#005dc6]'

function Icon({ name, active = false }: { name: IconName; active?: boolean }) {
  const paths: Record<IconName, ReactNode> = {
    pin: <><path d="M12 22s7-8 7-13a7 7 0 1 0-14 0c0 5 7 13 7 13Z" fill="currentColor" stroke="none" /><circle cx="12" cy="9" r="2.5" fill="white" stroke="none" /></>,
    bell: <><path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9ZM10 21a2 2 0 0 0 4 0" /><path d="M12 2V1" /></>,
    search: <><circle cx="10.5" cy="10.5" r="7.5" /><path d="m16 16 5 5" /></>,
    home: <path d="M3 10 12 2l9 8v10a2 2 0 0 1-2 2h-4v-7H9v7H5a2 2 0 0 1-2-2Z" fill={active ? '#b9dcff' : 'none'} />,
    calendar: <><rect x="3" y="5" width="18" height="16" rx="3" /><path d="M7 3v4m10-4v4M3 10h18M8 14h.01m4 0h.01m4 0h.01M8 17h.01m4 0h.01m4 0h.01" /></>,
    user: <><circle cx="12" cy="7" r="4" /><path d="M4 19c0-4 4-5 8-5s8 1 8 5c0 3-16 3-16 0Z" /></>,
    close: <path d="m6 6 12 12M18 6 6 18" />,
    back: <path d="m14 5-7 7 7 7" />,
    chevrons: <path d="m4 5 7 7-7 7m8-14 7 7-7 7" />,
  }
  return <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.55" strokeLinecap="round" strokeLinejoin="round" className="size-full">{paths[name]}</svg>
}

// The source frame provides one image. Window it to the original artwork slots.
function Art({ crop, className = '' }: { crop: Crop; className?: string }) {
  const [failed, setFailed] = useState(false)
  const [x, y, w, h] = crop
  return (
    <span className={`relative block overflow-hidden bg-[#ecebea] ${className}`} style={{ aspectRatio: `${w}/${h}` }}>
      {failed ? <span className="absolute inset-0 grid place-items-center px-2 text-center text-sm text-[#565656]">Image unavailable</span> :
        <img src={artwork} alt="" draggable={false} onError={() => setFailed(true)} className="pointer-events-none absolute max-w-none select-none" style={{ width: `${375 / w * 100}%`, height: `${1691 / h * 100}%`, left: `${-x / w * 100}%`, top: `${-y / h * 100}%` }} />}
    </span>
  )
}

function Section({ title, lines, onView, children }: { title: string; lines?: ReactNode; onView: () => void; children: ReactNode }) {
  return <section className="border-b-[6px] border-[#f0f0f0] py-[17px]">
    <div className="flex min-h-9 items-center justify-between gap-3 px-5 sm:px-7">
      <h2 className="text-[19px] leading-[1.05] font-extrabold tracking-[-0.025em]">{lines ?? title}</h2>
      <button onClick={onView} aria-label={`View all: ${title}`} className="-my-1 inline-flex min-h-11 shrink-0 items-center gap-0.5 rounded text-[13px] font-medium text-action hover:underline">
        View all <span className="size-3.5"><Icon name="chevrons" /></span>
      </button>
    </div>
    <div className="flex snap-x gap-2 overflow-x-auto px-5 pt-1 pb-1 [scrollbar-width:none] [&::-webkit-scrollbar]:hidden sm:gap-3 sm:px-7">{children}</div>
  </section>
}

function ServiceCard({ service, onChoose, className = '' }: { service: Service; onChoose: () => void; className?: string }) {
  return <button onClick={onChoose} className={`group min-w-0 rounded-[11px] text-left focus-visible:outline-offset-[-2px] ${className}`}>
    <Art crop={service.art} className="w-full rounded-[11px]" />
    <span className="mt-1.5 block text-[14px] leading-5 font-medium group-hover:text-action">{service.name}</span>
    <span className="mt-0.5 block text-[13px] leading-5 text-[#656565]">{service.detail}</span>
    <span className="block text-[13px] leading-5 text-[#696969]">Start at <span className="font-medium text-[#16803c]">{prices(service)}</span></span>
  </button>
}

function Modal({ title, children, close }: { title: string; children: ReactNode; close: () => void }) {
  const ref = useRef<HTMLDialogElement>(null)
  useEffect(() => {
    const dialog = ref.current!
    dialog.showModal()
    return () => dialog.close()
  }, [])
  return <dialog ref={ref} aria-labelledby="dialog-title" onCancel={event => { event.preventDefault(); close() }}
    onClick={event => { if (event.target === event.currentTarget) close() }}
    className="m-auto max-h-[90dvh] w-[calc(100%-2rem)] max-w-md overflow-auto rounded-2xl bg-white p-0 text-[#242424] shadow-xl backdrop:bg-black/40">
    <div className="p-5">
      <div className="mb-3 flex items-center justify-between gap-3">
        <h2 id="dialog-title" className="text-xl font-bold">{title}</h2>
        <button autoFocus onClick={close} aria-label="Close" className="-mr-2 grid size-11 shrink-0 place-items-center rounded-xl text-[#555] hover:bg-[#f1f1f1]"><span className="size-5"><Icon name="close" /></span></button>
      </div>
      {children}
    </div>
  </dialog>
}

function dateToday() {
  const now = new Date()
  return `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}-${String(now.getDate()).padStart(2, '0')}`
}

export default function App() {
  const [tab, setTab] = useState<Tab>('Home')
  const [city, setCity] = useState(cities[0])
  const [query, setQuery] = useState('')
  const [group, setGroup] = useState('')
  const [slide, setSlide] = useState(1)
  const [modal, setModal] = useState<'location' | 'notifications' | Service | null>(null)
  const [bookings, setBookings] = useState<Booking[]>([])
  const [notice, setNotice] = useState('')
  const main = useRef<HTMLElement>(null)
  const search = useRef<HTMLInputElement>(null)
  const hero = heroSlides[slide]
  const results = (groups[group] ?? allServices).filter(service => `${service.name} ${service.detail}`.toLowerCase().includes(query.trim().toLowerCase()))

  function navigate(next: Tab) {
    setTab(next)
    if (next === 'Search') { setGroup(''); setQuery('') }
    window.scrollTo(0, 0)
    requestAnimationFrame(() => (next === 'Search' ? search.current : main.current)?.focus())
  }
  function browse(name = '', focusSearch = false) {
    setGroup(name)
    setQuery('')
    setTab('Search')
    window.scrollTo(0, 0)
    requestAnimationFrame(() => (focusSearch ? search.current : main.current)?.focus())
  }
  function book(event: FormEvent<HTMLFormElement>, service: Service) {
    event.preventDefault()
    const form = new FormData(event.currentTarget)
    setBookings(items => [...items, { id: Date.now(), service, city, date: String(form.get('date')), time: String(form.get('time')) }])
    setModal(null)
    setNotice(`${service.name} added to your demo bookings.`)
    navigate('Booking')
  }

  return <div className="mx-auto min-h-dvh w-full max-w-[1000px] bg-[#fdfdfd] pb-[calc(72px+env(safe-area-inset-bottom))] sm:shadow-[0_0_35px_#00000008]">
    <header className="flex items-center justify-between gap-3 px-5 pt-2 pb-2 sm:px-7 sm:pt-4">
      <button onClick={() => setModal('location')} aria-haspopup="dialog" className="flex min-h-[52px] items-center gap-3 rounded text-left">
        <span className="size-[23px] shrink-0 text-[#818181]"><Icon name="pin" /></span>
        <span><span className="block text-[12px] leading-[18px] text-[#666]">Current Location</span><span className="flex items-center gap-3 text-[14px] font-medium">{city}<span aria-hidden="true" className="border-x-[4px] border-t-[6px] border-x-transparent border-t-[#818181]" /></span></span>
      </button>
      <button onClick={() => setModal('notifications')} aria-haspopup="dialog" aria-label="Notifications" className="-mr-[6px] grid size-11 place-items-center rounded-xl text-[#818181] hover:bg-[#efefef]"><span className="size-[22px]"><Icon name="bell" /></span></button>
    </header>

    <main ref={main} tabIndex={-1} className="outline-none">
      {tab === 'Home' && <>
        <div className="px-5 sm:px-7">
          <button onClick={() => browse('', true)} className="flex h-[52px] w-full items-center gap-3 rounded-[16px] bg-[#efefef] px-4 text-left text-[14px] text-[#686868] hover:bg-[#e8e8e8]"><span className="size-[23px] text-[#8b8b8b]"><Icon name="search" /></span>Search</button>
          <section aria-label="Featured services" className="mt-4">
            <div className="relative isolate flex min-h-[160px] items-center overflow-hidden rounded-[16px] bg-[#241811] sm:min-h-[220px]">
              <Art key={slide} crop={hero.service.art} className="absolute! inset-y-0 right-0 w-[65%] sm:w-[60%]" />
              <div className="pointer-events-none absolute inset-0 bg-[linear-gradient(90deg,#22120dfa_0%,#2a170f_32%,#2a170f00_61%)]" />
              <div className="relative px-4 py-3 text-white sm:px-8">
                <h1 className="text-[20px] leading-6 font-extrabold sm:text-3xl">{hero.title}</h1>
                <p className="mt-1 text-[13px] leading-[18px] whitespace-pre-line sm:text-[15px]">{hero.lines}</p>
                <button onClick={() => setModal(hero.service)} className="mt-1 inline-flex min-h-11 items-center rounded-lg text-[12px] font-medium text-[#202020]"><span className="rounded-[8px] bg-white px-4 py-1.5 hover:bg-[#e9f3ff]">Book Now</span></button>
              </div>
            </div>
            <div className="flex h-[24px] items-center justify-center" aria-label="Choose a featured service">
              {heroSlides.map(({ title }, index) => <button key={title} onClick={() => setSlide(index)} aria-label={`Show ${title}`} aria-pressed={index === slide} className="grid h-11 w-11 place-items-center rounded-full"><span className={`size-2 rounded-full ${index === slide ? 'bg-action' : 'bg-[#bcbcbc]'}`} /></button>)}
            </div>
          </section>
        </div>
        <Section title="Services" onView={() => browse()}>
          {categories.map(category => <button key={category.name} onClick={() => browse(category.name)} className="group w-[87px] shrink-0 snap-start scroll-ml-5 rounded-xl text-center sm:w-[105px]">
            <span className="grid h-[85px] place-items-center rounded-[16px] border border-[#ededed] group-hover:border-action"><Art crop={category.art} className="w-[66px]" /></span>
            <span className="mt-2 block text-[12px] leading-5 whitespace-nowrap">{category.name}</span>
          </button>)}
        </Section>
        <Section title="Cleaning & pest control" lines={<>Cleaning &amp;<br />pest control</>} onView={() => browse('Cleaning & pest control')}>
          {cleaning.map(service => <ServiceCard key={service.name} service={service} onChoose={() => setModal(service)} className="w-[clamp(145px,43.5vw,163px)] shrink-0 snap-start scroll-ml-5 sm:w-[210px]" />)}
        </Section>
        <Section title="Our Best Services" onView={() => browse('Our Best Services')}>
          {best.map(service => <ServiceCard key={service.name} service={service} onChoose={() => setModal(service)} className="w-[clamp(145px,43.5vw,163px)] shrink-0 snap-start scroll-ml-5 sm:w-[210px]" />)}
        </Section>
        <Section title="Next Thing On Your Mind" lines={<>Next Thing<br />On Your Mind</>} onView={() => browse('Next Thing On Your Mind')}>
          {packages.map(service => <button key={service.name} onClick={() => setModal(service)} className="group relative h-[174px] w-[122px] shrink-0 snap-start scroll-ml-5 overflow-hidden rounded-[11px] bg-[#faf9f7] text-[14px] leading-[17px] focus-visible:outline-offset-[-2px] sm:h-[205px] sm:w-[154px]">
            <Art crop={service.art} className="absolute! inset-x-0 bottom-0 h-[79%] w-full" />
            <span className="absolute inset-x-0 top-0 bg-linear-to-b from-[#fbfaf9] from-75% to-transparent px-2 pt-1.5 pb-5 group-hover:text-action">{service.name === 'Massage under ₹999' ? <>Massage<br />under ₹999</> : service.name === 'Haircut Offers' ? <>Haircut<br />Offers</> : <>Head to Toe<br />Packages</>}</span>
          </button>)}
        </Section>
        <Section title="Offers" onView={() => browse('Offers')}>
          {offers.map(service => <button key={service.name} onClick={() => setModal(service)} className="relative isolate flex min-h-[202px] w-[min(290px,82vw)] shrink-0 snap-start scroll-ml-5 flex-col justify-center overflow-hidden rounded-xl bg-[linear-gradient(145deg,#eae8e4_0%,#eae8e4_49%,#f5f2ee_50%,#f5f2ee_70%,#eae8e4_71%)] p-2 text-left focus-visible:outline-offset-[-2px]">
            <span className="max-w-[52%] text-[29px] leading-[1.02] font-extrabold">{service.name}</span>
            <span className="my-4 block h-0.5 w-6 bg-white" />
            <span className="max-w-[55%] text-[13px] leading-[17px]">{service.detail}<br />starting at {prices(service)}</span>
            <span className="absolute inset-y-[9%] right-0 flex w-[40%] flex-col justify-between overflow-hidden rounded-l-xl border-y border-l border-[#60564c] bg-[#f3e8d9]">
              <Art crop={service.art} className="h-full w-full" />
              <span className="absolute right-2 bottom-1 rounded-full bg-[#ffdb13] px-2 text-[11px] leading-[17px] font-extrabold whitespace-nowrap text-black">BUY NOW ›</span>
            </span>
          </button>)}
        </Section>
      </>}

      {tab === 'Search' && <div className="px-5 pt-3 pb-8 sm:px-7">
        <div className="mb-4 flex items-center gap-2">
          <button onClick={() => navigate('Home')} aria-label="Back to Home" className="-ml-2 grid size-11 place-items-center rounded-xl hover:bg-[#efefef]"><span className="size-5"><Icon name="back" /></span></button>
          <h1 className="text-xl font-extrabold">{group || 'Search services'}</h1>
        </div>
        <label className="flex min-h-[52px] items-center gap-3 rounded-2xl bg-[#efefef] px-4 text-[#686868]">
          <span className="size-[22px] shrink-0"><Icon name="search" /></span>
          <input ref={search} type="search" aria-label="Search services" value={query} onChange={event => setQuery(event.target.value)} placeholder="Search" className="h-11 min-w-0 flex-1 rounded bg-transparent text-sm text-[#242424]" />
        </label>
        <div className="my-4 flex flex-wrap gap-2" aria-label="Service filters">
          {['', ...categories.map(category => category.name), 'Offers'].map(name => <button key={name} onClick={() => setGroup(name)} aria-pressed={group === name} className={`min-h-11 rounded-full border px-3 text-sm ${group === name ? 'border-action bg-[#e9f3ff] text-[#0056b7]' : 'border-[#dedede] hover:bg-[#efefef]'}`}>{name || 'All services'}</button>)}
        </div>
        <p aria-live="polite" className="mb-3 text-sm text-[#626262]">{results.length} {results.length === 1 ? 'result' : 'results'}</p>
        {results.length ? <div className="grid grid-cols-2 gap-x-3 gap-y-5 sm:grid-cols-3 lg:grid-cols-4">{results.map(service => <ServiceCard key={service.name} service={service} onChoose={() => setModal(service)} />)}</div> : <p className="rounded-xl bg-[#f2f2f2] p-4 text-sm">No services match your search. Try another name or choose All services.</p>}
      </div>}

      {tab === 'Booking' && <div className="px-5 pt-5 pb-8 sm:px-7">
        <h1 className="mb-2 text-xl font-extrabold">Booking</h1>
        <p className="mb-4 text-sm text-[#626262]">Demo bookings are kept here until you refresh. No appointment is sent.</p>
        {notice && <p role="status" className="mb-4 rounded-xl bg-[#e8f4ea] p-3 text-sm text-[#215d32]">{notice}</p>}
        {bookings.length ? <ul className="grid gap-3 sm:grid-cols-2">{bookings.map(booking => <li key={booking.id} className="rounded-xl border border-[#e6e6e6] p-4">
          <h2 className="font-semibold">{booking.service.name}</h2>
          <p className="mt-1 text-sm text-[#626262]">{new Date(`${booking.date}T12:00:00`).toLocaleDateString(undefined, { dateStyle: 'medium' })} at {booking.time} · {booking.city}</p>
          <p className="mt-1 text-sm text-[#626262]">Starting at {prices(booking.service)}</p>
          <button onClick={() => { setBookings(items => items.filter(item => item.id !== booking.id)); setNotice(`${booking.service.name} removed from your demo bookings.`) }} className="mt-2 min-h-11 rounded-lg px-2 text-sm font-medium text-[#a32828] hover:bg-[#fff0f0]">Cancel booking</button>
        </li>)}</ul> : <div className="rounded-xl bg-[#f2f2f2] p-4"><p className="mb-3 text-sm">You don’t have any bookings yet.</p><button className={primary} onClick={() => browse()}>Browse services</button></div>}
      </div>}

      {tab === 'Profile' && <div className="px-5 pt-5 pb-8 sm:px-7">
        <h1 className="mb-3 text-xl font-extrabold">Profile</h1>
        <div className="max-w-md rounded-xl border border-[#e6e6e6] p-4">
          <h2 className="font-semibold">Guest profile</h2>
          <p className="mt-1 text-sm text-[#626262]">You’re browsing a demo. No account is required.</p>
          <button onClick={() => setModal('location')} className="mt-3 flex min-h-11 w-full items-center justify-between gap-2 rounded-lg bg-[#f2f2f2] px-3 text-left text-sm"><span>Current location</span><span className="font-medium text-[#0056b7]">{city}</span></button>
          <button onClick={() => navigate('Booking')} className="mt-2 flex min-h-11 w-full items-center justify-between rounded-lg bg-[#f2f2f2] px-3 text-left text-sm">My bookings <span className="font-medium text-[#0056b7]">{bookings.length}</span></button>
        </div>
      </div>}
    </main>

    <nav aria-label="Main navigation" className="fixed inset-x-0 bottom-0 z-10 mx-auto grid max-w-[1000px] grid-cols-4 border-t border-[#eee] bg-white pt-1 pb-[env(safe-area-inset-bottom)] shadow-[0_-3px_14px_#00000006]">
      {tabs.map(item => <button key={item.name} onClick={() => navigate(item.name)} aria-current={tab === item.name ? 'page' : undefined} className={`flex min-h-[60px] flex-col items-center justify-center gap-1 rounded-sm text-[12px] focus-visible:outline-offset-[-2px] ${tab === item.name ? 'font-medium text-action' : 'text-[#707070] hover:text-action'}`}><span className="size-6"><Icon name={item.icon} active={tab === item.name} /></span>{item.name}</button>)}
    </nav>

    {modal === 'location' && <Modal title="Current Location" close={() => setModal(null)}>
      <p className="mb-3 text-sm text-[#626262]">Choose where you’d like to book a service.</p>
      <div className="grid gap-2">{cities.map(option => <button aria-pressed={city === option} onClick={() => { setCity(option); setModal(null) }} key={option} className={`min-h-11 rounded-xl border px-3 text-left text-sm ${city === option ? 'border-action bg-[#e9f3ff] font-medium text-[#0056b7]' : 'border-[#dedede] hover:bg-[#f2f2f2]'}`}>{option}</button>)}</div>
    </Modal>}
    {modal === 'notifications' && <Modal title="Notifications" close={() => setModal(null)}>
      <p className="text-sm text-[#626262]">{bookings.length ? `You have ${bookings.length} upcoming demo ${bookings.length === 1 ? 'booking' : 'bookings'}.` : 'You’re all caught up. No notifications yet.'}</p>
      {bookings.length > 0 && <button className={`${primary} mt-4`} onClick={() => { setModal(null); navigate('Booking') }}>View bookings</button>}
    </Modal>}
    {modal && typeof modal === 'object' && <Modal title={modal.name} close={() => setModal(null)}>
      <p className="text-sm text-[#626262]">{modal.detail} · Starting at {prices(modal)}</p>
      <form onSubmit={event => book(event, modal)} className="mt-4 grid gap-3">
        <label className="grid gap-1 text-sm font-medium">Date<input className={field} name="date" type="date" min={dateToday()} defaultValue={dateToday()} required /></label>
        <label className="grid gap-1 text-sm font-medium">Time<select name="time" className={field} required>{['9:00 AM', '11:00 AM', '1:00 PM', '3:00 PM', '5:00 PM'].map(time => <option key={time}>{time}</option>)}</select></label>
        <p className="text-sm text-[#626262]">Location: {city}. This is a demo; no appointment or payment will be sent.</p>
        <button className={primary} type="submit">Confirm demo booking</button>
      </form>
    </Modal>}
  </div>
}
