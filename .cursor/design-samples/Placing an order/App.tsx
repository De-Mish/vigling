import { useEffect, useRef, useState } from "react";

const services = [
  { name: "Apartment", price: 49 },
  { name: "Waste Pipe Leakage", price: 29 },
];

const periods = [
  { title: "Morning", times: ["10:00", "10:45", "11:30"] },
  { title: "Afternoon", times: ["12:15", "01:00", "01:45", "02:30", "03:15", "04:00", "04:45", "05:30", "06:15", "07:00", "07:45"] },
] as const;

const basePrice = 90;
const total = services.reduce((price, item) => price + item.price, basePrice);
const weekday = new Intl.DateTimeFormat("en-US", { weekday: "short" });
const fullDate = new Intl.DateTimeFormat("en-US", { weekday: "long", month: "long", day: "numeric" });
const primary = "min-h-[58px] cursor-pointer rounded-2xl bg-[#007aff] px-4 text-center text-base font-medium text-white hover:bg-[#006be0] disabled:cursor-not-allowed disabled:bg-[#e9f1fc] disabled:text-[#515c6c]";

function nextDates() {
  const now = new Date();
  const untilMonday = (8 - now.getDay()) % 7;
  return Array.from({ length: 6 }, (_, i) =>
    new Date(now.getFullYear(), now.getMonth(), now.getDate() + untilMonday + i),
  );
}

function appointmentTime(time: string, period: string) {
  return `${time} ${period === "Morning" ? "AM" : "PM"}`;
}

function Services() {
  return (
    <ul aria-label="Services">
      {services.map(({ name, price }) => (
        <li className="flex min-h-[74px] items-center justify-between gap-3 border-b border-[#eee] py-3" key={name}>
          <div>
            <p className="text-base leading-6 font-medium">{name}</p>
            <p className="text-[13px] leading-5 text-[#757577]">Suited for repair or replacement</p>
          </div>
          <span className="shrink-0 text-lg font-medium text-[#25a652]">$ {price}</span>
        </li>
      ))}
    </ul>
  );
}

function Price() {
  return (
    <div>
      <p className="flex flex-wrap items-baseline gap-x-1 leading-6">
        <strong className="text-lg font-extrabold text-[#25a652]">${total}</strong>
        <span className="text-xs text-[#757577]">1 item</span>
      </p>
      <p className="text-xs leading-4 text-[#757577]">inc. of all taxes</p>
    </div>
  );
}

type Step = "services" | "appointment" | "review" | "done";

export default function App() {
  const [days] = useState(nextDates);
  const [day, setDay] = useState(2);
  const [selected, setSelected] = useState({ time: "11:30", period: "Morning" });
  const [step, setStep] = useState<Step>("appointment");
  const title = useRef<HTMLHeadingElement>(null);
  const previousStep = useRef(step);

  useEffect(() => {
    if (previousStep.current === step) return;
    previousStep.current = step;
    title.current?.focus();
    window.scrollTo(0, 0);
  }, [step]);

  const heading = {
    services: "Cleaning Control",
    appointment: "Cleaning Control",
    review: "Review appointment",
    done: "Appointment selected",
  }[step];

  function goBack() {
    setStep(step === "appointment" ? "services" : step === "done" ? "review" : "appointment");
  }

  return (
    <div className="flex min-h-dvh flex-col bg-[#fdfdfd] text-[#202020]">
      <header className="border-b-[6px] border-[#eee]">
        <div className="mx-auto flex min-h-[78px] w-full max-w-[640px] items-center gap-5 px-5">
          {step !== "services" && (
            <button
              type="button"
              aria-label="Go back"
              onClick={goBack}
              className="grid size-12 shrink-0 cursor-pointer place-items-center rounded-full bg-[#efefef] text-[#797c80] hover:bg-[#e5e5e5]"
            >
              <svg aria-hidden="true" width="20" height="20" viewBox="0 0 20 20" fill="none">
                <path d="m13 3-7 7 7 7" stroke="currentColor" strokeWidth="2.8" />
              </svg>
            </button>
          )}
          <h1 ref={title} tabIndex={-1} className="text-lg leading-6 font-extrabold tracking-[0.01em]">{heading}</h1>
        </div>
      </header>

      <main className="mx-auto w-full max-w-[640px] flex-1">
        {(step === "services" || step === "appointment") && (
          <div className="px-5"><Services /></div>
        )}

        {step === "appointment" && (
          <section aria-labelledby="appointment" className="pt-[18px] pb-[30px]">
            <h2 id="appointment" className="px-5 text-base leading-6 font-medium">Appointment</h2>
            <div role="group" aria-label="Appointment date" className="mt-[9px] grid grid-cols-6 gap-1.5 px-2 sm:gap-2 sm:px-5">
              {days.map((date, index) => (
                <button
                  key={date.toDateString()}
                  type="button"
                  aria-label={fullDate.format(date)}
                  aria-pressed={day === index}
                  onClick={() => {
                    if (day !== index) {
                      setDay(index);
                      setSelected({ time: "", period: "" });
                    }
                  }}
                  className={`flex h-[76px] min-w-0 cursor-pointer flex-col items-center justify-center gap-2 rounded-2xl border text-xs font-medium ${day === index ? "border-transparent bg-linear-to-br from-[#9fceff] to-[#007aff] text-white shadow-[0_6px_12px_-7px_#007aff]" : "border-[#eee] text-black hover:bg-[#f2f6fa]"}`}
                >
                  <span className="text-2xl leading-7 font-extrabold">{date.getDate()}</span>
                  <span>{weekday.format(date)}</span>
                </button>
              ))}
            </div>

            <div className="relative mx-5 mt-4 max-w-[450px] space-y-[10px] pl-[23px] before:absolute before:top-3 before:bottom-1 before:left-[3px] before:w-0.5 before:bg-[#eee]">
              {periods.map(({ title: period, times }) => (
                <section key={period} aria-label={`${period} times`} className="relative">
                  <h3 className="mb-1.5 text-base leading-6 font-medium text-black before:absolute before:top-2 before:-left-[23px] before:size-2 before:rounded-full before:bg-[#ffcc4b]">{period}</h3>
                  <div role="group" aria-label={`${period} appointment times`} className="grid max-w-[282px] grid-cols-4 gap-x-2.5 gap-y-2 sm:max-w-none">
                    {times.map((time) => {
                      const unavailable = time === "01:45";
                      const active = selected.time === time && selected.period === period;
                      return (
                        <button
                          key={time}
                          type="button"
                          aria-label={`${appointmentTime(time, period)}${unavailable ? ", unavailable" : ""}`}
                          aria-pressed={active}
                          disabled={unavailable}
                          onClick={() => setSelected({ time, period })}
                          className={`min-h-11 rounded-2xl border px-0.5 text-sm font-medium ${unavailable ? "border-[#eee] bg-[#eee] text-[#77777b]" : active ? "cursor-pointer border-[#007aff] bg-[#e8f2ff] text-[#005fc7]" : "cursor-pointer border-[#eee] hover:bg-[#f2f6fa]"}`}
                        >{time}</button>
                      );
                    })}
                  </div>
                </section>
              ))}
            </div>
          </section>
        )}

        {(step === "review" || step === "done") && (
          <section className="space-y-5 px-5 py-6">
            <div className="rounded-2xl border border-[#eee] p-5">
              <h2 className="text-base font-semibold">Appointment</h2>
              <p className="mt-2 text-base">{fullDate.format(days[day])} at {appointmentTime(selected.time, selected.period)}</p>
              <p className="mt-2 text-sm leading-6 text-[#616165]">
                {step === "review" ? "This is a demo. No booking or payment will be made." : "Your selection was confirmed for this session. No booking or payment was made."}
              </p>
            </div>
            <Services />
            <div className="flex items-center justify-between gap-4 text-sm">
              <span>Cleaning service</span><span>${basePrice}</span>
            </div>
          </section>
        )}
      </main>

      <footer className="sticky bottom-0 z-10 bg-[#fdfdfd] shadow-[0_-12px_36px_#00000008]">
        <div className="mx-auto grid w-full max-w-[640px] grid-cols-[minmax(0,0.58fr)_minmax(0,1fr)] items-center gap-2.5 px-5 pt-[13px] pb-[max(14px,env(safe-area-inset-bottom))]">
          <Price />
          {step === "appointment" && <button type="button" className={primary} disabled={!selected.time} onClick={() => setStep("review")}>Proceed</button>}
          {step === "services" && <button type="button" className={primary} onClick={() => setStep("appointment")}>Choose appointment</button>}
          {step === "review" && <button type="button" className={primary} onClick={() => setStep("done")}>Confirm appointment</button>}
          {step === "done" && <button type="button" className={primary} onClick={() => setStep("appointment")}>Edit appointment</button>}
        </div>
      </footer>
    </div>
  );
}
