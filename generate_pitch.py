from pptx import Presentation
from pptx.util import Inches, Pt, Emu
from pptx.dml.color import RGBColor
from pptx.enum.text import PP_ALIGN
from pptx.util import Inches, Pt

BLUE = RGBColor(0x00, 0x4B, 0x8D)
TEAL = RGBColor(0x00, 0x96, 0x88)
WHITE = RGBColor(0xFF, 0xFF, 0xFF)
DARK = RGBColor(0x1A, 0x1A, 0x2E)
LIGHT_BG = RGBColor(0xF4, 0xF7, 0xFB)
ACCENT = RGBColor(0xFF, 0x6F, 0x00)

prs = Presentation()
prs.slide_width = Inches(13.33)
prs.slide_height = Inches(7.5)

def blank_slide(prs):
    blank_layout = prs.slide_layouts[6]
    return prs.slides.add_slide(blank_layout)

def bg(slide, color):
    fill = slide.background.fill
    fill.solid()
    fill.fore_color.rgb = color

def add_rect(slide, l, t, w, h, color):
    shape = slide.shapes.add_shape(1, Inches(l), Inches(t), Inches(w), Inches(h))
    shape.fill.solid()
    shape.fill.fore_color.rgb = color
    shape.line.fill.background()
    return shape

def add_text(slide, text, l, t, w, h, size, bold=False, color=WHITE, align=PP_ALIGN.LEFT, italic=False):
    txBox = slide.shapes.add_textbox(Inches(l), Inches(t), Inches(w), Inches(h))
    tf = txBox.text_frame
    tf.word_wrap = True
    p = tf.paragraphs[0]
    p.alignment = align
    run = p.add_run()
    run.text = text
    run.font.size = Pt(size)
    run.font.bold = bold
    run.font.italic = italic
    run.font.color.rgb = color
    return txBox

def add_para(slide, lines, l, t, w, h, size, color=DARK):
    txBox = slide.shapes.add_textbox(Inches(l), Inches(t), Inches(w), Inches(h))
    tf = txBox.text_frame
    tf.word_wrap = True
    first = True
    for line in lines:
        if first:
            p = tf.paragraphs[0]
            first = False
        else:
            p = tf.add_paragraph()
        p.space_before = Pt(4)
        run = p.add_run()
        run.text = line
        run.font.size = Pt(size)
        run.font.color.rgb = color

# ── SLIDE 1: Title ──────────────────────────────────────────────
s1 = blank_slide(prs)
bg(s1, DARK)
add_rect(s1, 0, 0, 13.33, 7.5, DARK)
add_rect(s1, 0, 0, 5.2, 7.5, BLUE)
add_rect(s1, 5.2, 0, 0.08, 7.5, TEAL)
add_text(s1, "M-CARE", 0.4, 1.2, 4.6, 1.4, 72, bold=True, color=WHITE)
add_text(s1, "Maternal Community\nAlert, Response &\nReferral System", 0.4, 2.8, 4.6, 2.0, 22, color=RGBColor(0xB0,0xC8,0xE8))
add_text(s1, "Proactive early warning-sign reporting\nconnecting mothers to CHWs and health\nfacilities across Rwanda.", 5.6, 2.2, 7.2, 2.0, 18, color=RGBColor(0xCC,0xDD,0xEE))
add_text(s1, "Basic phones  ·  Smartphones  ·  Kinyarwanda & English", 5.6, 4.4, 7.2, 0.6, 13, color=TEAL, italic=True)
add_text(s1, "Pilot Pitch  |  2025", 5.6, 6.6, 7.2, 0.6, 11, color=RGBColor(0x88,0x99,0xAA))

# ── SLIDE 2: The Problem ─────────────────────────────────────────
s2 = blank_slide(prs)
bg(s2, LIGHT_BG)
add_rect(s2, 0, 0, 13.33, 1.1, BLUE)
add_text(s2, "THE PROBLEM", 0.4, 0.18, 12, 0.7, 28, bold=True, color=WHITE)
add_text(s2, "Warning signs go unheard between visits", 0.4, 0.55, 12, 0.5, 14, color=RGBColor(0xB0,0xC8,0xE8))

stats = [("38%", "Delay in\nseeking care"), ("54%", "Delayed or\ninadequate care"), ("7.9%", "Delay reaching\na facility")]
positions = [0.5, 4.5, 8.5]
for (pct, label), x in zip(stats, positions):
    add_rect(s2, x, 1.3, 3.8, 2.2, BLUE)
    add_text(s2, pct, x+0.2, 1.35, 3.4, 1.2, 48, bold=True, color=ACCENT, align=PP_ALIGN.CENTER)
    add_text(s2, label, x+0.2, 2.55, 3.4, 0.8, 13, color=WHITE, align=PP_ALIGN.CENTER)

add_text(s2, "Source: Rwanda MoH HSSP V (2024/25–2028/29) — % of maternal death delay categories", 0.4, 3.65, 12.5, 0.4, 10, color=RGBColor(0x88,0x88,0x88), italic=True)

problem = (
    "Pregnant women in Rwanda struggle to report potential maternal warning signs and receive timely "
    "follow-up between antenatal care visits. There is no consistently accessible, proactive mother-level "
    "channel that connects reports from both basic-phone and smartphone users to the existing CHW and "
    "facility pathway. These delays are preventable — and the gap is in the first mile."
)
add_text(s2, problem, 0.4, 4.1, 12.5, 2.8, 13, color=DARK)

# ── SLIDE 3: The Solution ────────────────────────────────────────
s3 = blank_slide(prs)
bg(s3, DARK)
add_rect(s3, 0, 0, 13.33, 1.1, TEAL)
add_text(s3, "THE SOLUTION", 0.4, 0.18, 12, 0.7, 28, bold=True, color=WHITE)
add_text(s3, "M-CARE lets mothers raise alerts directly", 0.4, 0.55, 12, 0.5, 14, color=DARK)

quote = '"M-CARE enables early self-reporting via mobile app or proactive voice calls for timely maternal follow-up."'
add_text(s3, quote, 0.5, 1.25, 12.3, 0.9, 14, italic=True, color=TEAL, align=PP_ALIGN.CENTER)

steps = [
    ("01", "MOTHER", "Reports /\nresponds"),
    ("02", "M-CARE", "Captures &\nroutes"),
    ("03", "CHW", "Receives\nalert"),
    ("04", "FACILITY", "Assesses &\nrefers"),
]
xs = [0.4, 3.55, 6.7, 9.85]
for (num, title, desc), x in zip(steps, xs):
    add_rect(s3, x, 2.3, 3.0, 3.2, BLUE)
    add_text(s3, num, x+0.15, 2.4, 2.7, 0.7, 30, bold=True, color=TEAL)
    add_text(s3, title, x+0.15, 3.1, 2.7, 0.6, 16, bold=True, color=WHITE)
    add_text(s3, desc, x+0.15, 3.75, 2.7, 0.9, 13, color=RGBColor(0xCC,0xDD,0xEE))

add_text(s3, "Earlier reporting between ANC visits  ·  Basic phones & smartphones  ·  Non-diagnostic  ·  Complements ANC, CHWs & MoH systems", 0.4, 5.75, 12.5, 0.5, 11, color=RGBColor(0x88,0x99,0xAA), align=PP_ALIGN.CENTER, italic=True)

# ── SLIDE 4: How It Works ────────────────────────────────────────
s4 = blank_slide(prs)
bg(s4, LIGHT_BG)
add_rect(s4, 0, 0, 13.33, 1.1, BLUE)
add_text(s4, "HOW IT WORKS", 0.4, 0.18, 12, 0.7, 28, bold=True, color=WHITE)
add_text(s4, "Four steps from alert to follow-up — IVR (basic phones) or mobile app (smartphones)", 0.4, 0.55, 12, 0.5, 13, color=RGBColor(0xB0,0xC8,0xE8))

cols = [
    ("ENTRY POINT", "Scheduled voice\ncheck-in or\napp open"),
    ("CORE ACTION", "Confirm well-being\nor report symptoms\nvia keypad, text,\nor voice"),
    ("SYSTEM RESPONSE", "Logs response &\nroutes priority alerts\nusing clinical rules.\nImmediate bilingual\nsafety guidance shown"),
    ("OUTCOME", "CHW follows up;\nfacility assesses\nand tracks referral\nthrough dashboard"),
]
colors = [BLUE, TEAL, RGBColor(0x00,0x6B,0x7A), RGBColor(0x00,0x3D,0x6B)]
xs = [0.3, 3.55, 6.8, 10.05]
for (title, body), color, x in zip(cols, colors, xs):
    add_rect(s4, x, 1.3, 3.0, 4.8, color)
    add_text(s4, title, x+0.15, 1.4, 2.7, 0.7, 13, bold=True, color=WHITE)
    add_rect(s4, x+0.15, 2.1, 2.7, 0.04, WHITE)
    add_text(s4, body, x+0.15, 2.25, 2.7, 3.5, 12, color=WHITE)

# ── SLIDE 5: What Is Built ───────────────────────────────────────
s5 = blank_slide(prs)
bg(s5, DARK)
add_rect(s5, 0, 0, 13.33, 1.1, TEAL)
add_text(s5, "WHAT IS BUILT", 0.4, 0.18, 12, 0.7, 28, bold=True, color=WHITE)
add_text(s5, "M-CARE is not a concept — it is a functioning system", 0.4, 0.55, 12, 0.5, 14, color=DARK)

features_l = [
    "✔  Web clinical dashboard for CHWs & facility staff",
    "✔  React Native mobile app for mothers (smartphones)",
    "✔  Bilingual IVR — Kinyarwanda & English (basic phones)",
    "✔  Outbound Asterisk voice call engine with priority queue",
    "✔  Consent-gated call scheduling & retry logic",
]
features_r = [
    "✔  AI maternal intelligence — symptom cue extraction",
    "✔  Kinyarwanda speech recognition service",
    "✔  RAG-based maternal knowledge chatbot",
    "✔  Structured symptom reporting + immediate safety guidance",
    "✔  Full audit log, RBAC, Rwanda admin geography",
]
for i, f in enumerate(features_l):
    add_text(s5, f, 0.4, 1.3 + i*0.95, 6.2, 0.8, 13, color=WHITE)
for i, f in enumerate(features_r):
    add_text(s5, f, 6.9, 1.3 + i*0.95, 6.0, 0.8, 13, color=WHITE)

add_rect(s5, 0.4, 6.55, 12.5, 0.06, TEAL)
add_text(s5, "Built on PHP · MySQL/MariaDB · Python FastAPI · React Native · Asterisk 22  —  Ready for pilot deployment", 0.4, 6.65, 12.5, 0.5, 11, color=TEAL, align=PP_ALIGN.CENTER, italic=True)

# ── SLIDE 6: Market Opportunity ──────────────────────────────────
s6 = blank_slide(prs)
bg(s6, LIGHT_BG)
add_rect(s6, 0, 0, 13.33, 1.1, BLUE)
add_text(s6, "MARKET OPPORTUNITY", 0.4, 0.18, 12, 0.7, 28, bold=True, color=WHITE)
add_text(s6, "Regional need with a focused Rwanda entry point", 0.4, 0.55, 12, 0.5, 13, color=RGBColor(0xB0,0xC8,0xE8))

markets = [
    ("TAM", "~40.7M", "Sub-Saharan Africa\nannual births (2024)", "Long-term market"),
    ("SAM", "32,303", "Nyagatare + Kicukiro\nbirths (2024)", "Pilot-district base"),
    ("SOM", "1,000–1,500", "Enrolled mothers\n(12-month pilot)", "Pilot target"),
]
mcolors = [BLUE, TEAL, ACCENT]
xs = [0.4, 4.65, 8.9]
for (label, num, desc, tag), color, x in zip(markets, mcolors, xs):
    add_rect(s6, x, 1.3, 3.9, 3.8, color)
    add_text(s6, label, x+0.2, 1.4, 3.5, 0.6, 18, bold=True, color=WHITE)
    add_text(s6, num, x+0.2, 2.0, 3.5, 1.0, 28, bold=True, color=WHITE, align=PP_ALIGN.CENTER)
    add_text(s6, desc, x+0.2, 3.05, 3.5, 0.8, 12, color=WHITE, align=PP_ALIGN.CENTER)
    add_text(s6, tag, x+0.2, 3.9, 3.5, 0.6, 11, color=RGBColor(0xDD,0xEE,0xFF), align=PP_ALIGN.CENTER, italic=True)

add_text(s6, "SAM: Nyagatare 18,521 + Kicukiro 13,782 births  |  Sources: UN DESA World Population Prospects 2024; NISR Rwanda Vital Statistics 2024", 0.4, 5.3, 12.5, 0.4, 10, color=RGBColor(0x88,0x88,0x88), italic=True)
add_text(s6, "Rwanda is the entry point — a high-trust, digitally progressive health system with strong CHW infrastructure and MoH commitment to maternal health innovation.", 0.4, 5.8, 12.5, 1.2, 13, color=DARK)

# ── SLIDE 7: Business Model ──────────────────────────────────────
s7 = blank_slide(prs)
bg(s7, DARK)
add_rect(s7, 0, 0, 13.33, 1.1, BLUE)
add_text(s7, "BUSINESS MODEL & SUSTAINABILITY", 0.4, 0.18, 12, 0.7, 28, bold=True, color=WHITE)
add_text(s7, "Partner-funded pilot, MoH-integrated model — institutions fund the platform, not mothers", 0.4, 0.55, 12, 0.5, 13, color=RGBColor(0xB0,0xC8,0xE8))

boxes = [
    ("PILOT FUNDING", "Donors & development\npartners fund deployment,\ntraining & evaluation."),
    ("PUBLIC-SECTOR\nPARTNERS", "MoH, RBC, districts &\nfacilities co-design\nworkflows & integration."),
    ("LONG-TERM\nSUSTAINABILITY", "Service agreements:\nhosting, support,\ntraining & voice/SMS."),
]
bcolors = [TEAL, BLUE, RGBColor(0x00,0x5C,0x6E)]
xs = [0.4, 4.65, 8.9]
for (title, body), color, x in zip(boxes, bcolors, xs):
    add_rect(s7, x, 1.3, 3.9, 3.0, color)
    add_text(s7, title, x+0.2, 1.4, 3.5, 0.8, 14, bold=True, color=WHITE)
    add_text(s7, body, x+0.2, 2.3, 3.5, 1.8, 13, color=WHITE)

add_rect(s7, 0.4, 4.55, 12.5, 0.06, TEAL)
add_text(s7, "Integration principle: M-CARE → national interoperability → CHW & facility workflows", 0.4, 4.7, 12.5, 0.5, 13, color=TEAL, align=PP_ALIGN.CENTER)
add_text(s7, "Pilot validates: operational fit  ·  response time  ·  referral completion  ·  cost/mother  ·  funding readiness", 0.4, 5.3, 12.5, 0.5, 12, color=RGBColor(0xCC,0xDD,0xEE), align=PP_ALIGN.CENTER)

# ── SLIDE 8: Go-To-Market ────────────────────────────────────────
s8 = blank_slide(prs)
bg(s8, LIGHT_BG)
add_rect(s8, 0, 0, 13.33, 1.1, TEAL)
add_text(s8, "GO-TO-MARKET & PILOT PLAN", 0.4, 0.18, 12, 0.7, 28, bold=True, color=WHITE)
add_text(s8, "Two-district pilot, then partner-led expansion", 0.4, 0.55, 12, 0.5, 13, color=DARK)

add_rect(s8, 0.4, 1.25, 5.9, 2.5, BLUE)
add_text(s8, "NYAGATARE  |  EASTERN PROVINCE", 0.6, 1.35, 5.5, 0.5, 13, bold=True, color=WHITE)
add_text(s8, "Rural/mixed district — testing voice-first\naccess and CHW follow-up.\n\n18,521 births (2024)", 0.6, 1.9, 5.5, 1.6, 12, color=WHITE)

add_rect(s8, 6.9, 1.25, 5.9, 2.5, TEAL)
add_text(s8, "KICUKIRO  |  CITY OF KIGALI", 7.1, 1.35, 5.5, 0.5, 13, bold=True, color=WHITE)
add_text(s8, "Urban district — testing app workflows\nand facility coordination.\n\n13,782 births (2024)", 7.1, 1.9, 5.5, 1.6, 12, color=WHITE)

phases = [
    ("0–3\nMONTHS", "Co-design,\napprovals &\nsafety review"),
    ("4–9\nMONTHS", "Pilot launch,\nonboarding &\nmonitoring"),
    ("10–12\nMONTHS", "Evaluate referrals,\nUX & cost\nper mother"),
    ("12–24\nMONTHS", "Scale to new\ndistricts with\npartners"),
]
pcolors = [BLUE, TEAL, RGBColor(0x00,0x6B,0x7A), RGBColor(0x00,0x3D,0x6B)]
xs = [0.4, 3.55, 6.7, 9.85]
for (period, desc), color, x in zip(phases, pcolors, xs):
    add_rect(s8, x, 4.0, 3.0, 2.9, color)
    add_text(s8, period, x+0.15, 4.1, 2.7, 0.8, 14, bold=True, color=WHITE, align=PP_ALIGN.CENTER)
    add_text(s8, desc, x+0.15, 4.95, 2.7, 1.7, 12, color=WHITE, align=PP_ALIGN.CENTER)

# ── SLIDE 9: The Ask ─────────────────────────────────────────────
s9 = blank_slide(prs)
bg(s9, DARK)
add_rect(s9, 0, 0, 13.33, 1.1, ACCENT)
add_text(s9, "THE ASK", 0.4, 0.18, 12, 0.7, 28, bold=True, color=WHITE)
add_text(s9, "Partner with us to pilot M-CARE", 0.4, 0.55, 12, 0.5, 14, color=WHITE)

add_text(s9, "$50,000 USD", 0.4, 1.2, 6.0, 1.1, 52, bold=True, color=ACCENT)
add_text(s9, "12-month pilot  ·  Nyagatare & Kicukiro  ·  1,000–1,500 mothers", 0.4, 2.35, 6.5, 0.5, 13, color=RGBColor(0xCC,0xDD,0xEE), italic=True)

budget = [
    ("Infrastructure & Hosting", "$4,000"),
    ("Voice & Telecom — MTN Unicall SIP", "$8,000"),
    ("Onboarding, CHW & Facility Training", "$10,000"),
    ("Team Operational Costs (12 months)", "$22,000"),
    ("Monitoring, Evaluation & Reporting", "$6,000"),
]
for i, (item, amt) in enumerate(budget):
    y = 1.25 + i * 0.72
    add_rect(s9, 6.8, y, 6.1, 0.6, BLUE)
    add_text(s9, item, 6.95, y+0.08, 4.2, 0.5, 12, color=WHITE)
    add_text(s9, amt, 11.2, y+0.08, 1.5, 0.5, 12, bold=True, color=ACCENT, align=PP_ALIGN.RIGHT)

add_rect(s9, 6.8, 4.85, 6.1, 0.06, ACCENT)
add_text(s9, "TOTAL", 6.95, 4.95, 4.2, 0.5, 13, bold=True, color=WHITE)
add_text(s9, "$50,000", 11.2, 4.95, 1.5, 0.5, 13, bold=True, color=ACCENT, align=PP_ALIGN.RIGHT)

add_text(s9, "= $40 per mother for a full year of proactive monitoring, bilingual voice check-ins,\nCHW-linked alert routing, and referral tracking.", 0.4, 3.1, 6.2, 1.2, 12, color=RGBColor(0xCC,0xDD,0xEE))

asks = ["Donor / development partner funding", "MoH & RBC approvals & integration", "District, facility & CHW partnerships"]
for i, a in enumerate(asks):
    add_rect(s9, 0.4, 5.6 + i*0.55, 6.2, 0.45, TEAL)
    add_text(s9, "▶  " + a, 0.55, 5.65 + i*0.55, 6.0, 0.4, 12, color=WHITE)

# ── SLIDE 10: Team ───────────────────────────────────────────────
s10 = blank_slide(prs)
bg(s10, LIGHT_BG)
add_rect(s10, 0, 0, 13.33, 1.1, BLUE)
add_text(s10, "THE TEAM", 0.4, 0.18, 12, 0.7, 28, bold=True, color=WHITE)
add_text(s10, "Cross-functional health, delivery & tech team", 0.4, 0.55, 12, 0.5, 13, color=RGBColor(0xB0,0xC8,0xE8))

members = [
    ("Arsene MUSAFIRI\nIngenzi", "Health Informatician\nClinical workflows &\ninteroperability"),
    ("Daniel\nNdamukunda", "Backend Engineer\nAPIs, data, integration\n& security"),
    ("Alice\nMutuyimana", "Project Manager\n& UI/UX Designer\nDelivery & multilingual UX"),
    ("Edmond\nNiyomudendezo", "Frontend Engineer\nMother, CHW &\nclinician UI"),
]
xs = [0.4, 3.55, 6.7, 9.85]
for (name, role), x in zip(members, xs):
    add_rect(s10, x, 1.3, 3.0, 4.5, BLUE)
    add_rect(s10, x+0.6, 1.5, 1.8, 1.8, RGBColor(0x00,0x60,0xA0))
    add_text(s10, "👤", x+0.9, 1.7, 1.4, 1.2, 36, align=PP_ALIGN.CENTER)
    add_text(s10, name, x+0.15, 3.45, 2.7, 0.8, 13, bold=True, color=WHITE, align=PP_ALIGN.CENTER)
    add_text(s10, role, x+0.15, 4.3, 2.7, 1.3, 11, color=RGBColor(0xCC,0xDD,0xEE), align=PP_ALIGN.CENTER)

add_rect(s10, 3.67, 6.1, 6.0, 0.7, TEAL)
add_text(s10, "MENTORSHIP: RDHMP — ICT Chamber Rwanda", 3.67, 6.15, 6.0, 0.6, 13, bold=True, color=WHITE, align=PP_ALIGN.CENTER)

# ── SLIDE 11: Thank You ──────────────────────────────────────────
s11 = blank_slide(prs)
bg(s11, DARK)
add_rect(s11, 0, 0, 13.33, 7.5, DARK)
add_rect(s11, 0, 0, 13.33, 0.18, TEAL)
add_rect(s11, 0, 7.32, 13.33, 0.18, TEAL)
add_text(s11, "Thank You", 0.5, 1.5, 12.3, 1.8, 64, bold=True, color=WHITE, align=PP_ALIGN.CENTER)
add_text(s11, "Let's bring M-CARE to maternal care.", 0.5, 3.4, 12.3, 0.9, 24, color=TEAL, align=PP_ALIGN.CENTER, italic=True)
add_text(s11, "Seeking pilot funding and MoH, RBC, district, and development partnerships\nfor a 12-month validation pilot in Nyagatare and Kicukiro.", 0.5, 4.5, 12.3, 1.2, 14, color=RGBColor(0xCC,0xDD,0xEE), align=PP_ALIGN.CENTER)
add_text(s11, "mcare.rw  ·  Rwanda  ·  2025", 0.5, 6.5, 12.3, 0.6, 12, color=RGBColor(0x88,0x99,0xAA), align=PP_ALIGN.CENTER)

prs.save("/opt/lampp/htdocs/care11/MCARE_Pitch_2025.pptx")
print("Done: MCARE_Pitch_2025.pptx")
