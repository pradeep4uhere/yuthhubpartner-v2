import "./PartnerWorkspace.css";

const features = [
    {
        icon: "01",
        title: "Learner Mobilisation",
        description:
            "Information on learners mobilised and onboarded via YouthHub pathways",
    },
    {
        icon: "02",
        title: "Events Management",
        description: "Create and manage skilling and outreach events",
    },
    {
        icon: "03",
        title: "Progress Tracking",
        description:
            "Track learner progress, course completion, and certification",
    },
    {
        icon: "04",
        title: "Placement Support",
        description:
            "Support job matching, interviews, and placement workflows",
    },
    {
        icon: "05",
        title: "Document Verification",
        description:
            "Upload and manage verification and social protection documents",
    },
    {
        icon: "06",
        title: "Real-time Monitoring",
        description:
            "Monitor real-time status of learner applications and outcomes",
    },
];

export default function PartnerWorkspace({ partnerName }) {
    return (
        <main className="workspace">
            <div className="workspace__glow workspace__glow--one" />
            <div className="workspace__glow workspace__glow--two" />

            <header className="workspace__header">
                <a
                    className="brand"
                    href="/"
                    aria-label="YouthHub Partner home"
                >
                    <span className="brand__mark">
                        <img src="/icon.png" alt="YouthHub Partner" />
                    </span>

                    <span className="brand__name">
                        YouthHub <strong>Partner</strong>
                    </span>
                </a>

                <div className="workspace__status">
                    <span className="status__dot" />
                    Youthhub Partner Platform
                </div>
            </header>

            <section className="welcome">
                <div className="welcome__top">
                    <div className="welcome__brand">
                        <img src="/logo.png" alt="YouthHub Partner" />
                    </div>

                    <span className="welcome__tag">
                        <span className="welcome__tag-dot" />
                        DIGITAL GIRLS HUB INITIATIVE
                    </span>
                </div>

                <div className="welcome__hero">
                    <p className="welcome__eyebrow">
                        EMPOWERING PARTNERS. CREATING OPPORTUNITIES.
                    </p>

                    <h1 id="welcome-title">
                        Youthhub Partner
                        <span>App</span>
                    </h1>

                    <div className="welcome__rule" />

                    <p className="welcome__intro">
                        Connecting partners, empowering young women, and
                        creating pathways to a brighter future.
                    </p>
                </div>

                <div className="welcome__content">
                    <div className="welcome__about">
                        <span className="section__label">
                            ABOUT THE PLATFORM
                        </span>

                        <p className="welcome__copy">
                            The <strong>Youthhub Partner App</strong> is the
                            official platform for field and implementation
                            partners of the <strong>Digital Girls Hub</strong>{" "}
                            initiative, developed by{" "}
                            <strong>UNICEF YuWaah</strong> to accelerate
                            skilling, employment, and social protection outcomes
                            for young women (18–29 years) across India.
                        </p>

                        <p className="welcome__copy">
                            Designed for CSCs, VLEs, and implementation
                            partners, the app enables seamless mobilisation,
                            learner onboarding, progress tracking, placement
                            coordination, and verification through the YouthHub
                            ecosystem.
                        </p>
                    </div>

                    <div className="welcome__features-section">
                        <div className="features__heading">
                            <div>
                                <span className="section__label">
                                    PLATFORM CAPABILITIES
                                </span>
                                <h2>
                                    Key Features of the
                                    <span> YuWaah Partner App</span>
                                </h2>
                            </div>

                            <span className="features__count">06 FEATURES</span>
                        </div>

                        <div className="welcome__features">
                            {features.map((feature) => (
                                <article
                                    className="feature-card"
                                    key={feature.icon}
                                >
                                    <div className="feature-card__top">
                                        <span className="feature-card__icon">
                                            {feature.icon}
                                        </span>
                                        <span className="feature-card__arrow">
                                            ↗
                                        </span>
                                    </div>

                                    <h3>{feature.title}</h3>
                                    <p>{feature.description}</p>
                                </article>
                            ))}
                        </div>
                    </div>

                    <div className="welcome__mission">
                        <div className="mission__icon">✦</div>
                        <p>
                            By connecting last-mile partners to a unified
                            digital system, the YuWaah Partner App ensures every
                            girl reached is tracked, supported, and connected to
                            opportunities.
                        </p>
                    </div>
                </div>

                <div className="welcome__actions">
                    <div className="welcome__action-copy">
                        <strong>Ready to get started?</strong>
                        <span>Access your YouthHub Partner workspace.</span>
                    </div>

                    <a href="/field-agent/login" className="welcome__login">
                        Login to Partner App
                        <span aria-hidden="true">→</span>
                    </a>
                </div>
            </section>

            <footer className="workspace__footer">
                <span>© {new Date().getFullYear()} YOUTHHUB PARTNER</span>
                <span>Email: support@youthhubpartner.org</span>
            </footer>
        </main>
    );
}
