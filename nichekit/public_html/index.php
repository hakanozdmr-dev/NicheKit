<?php 
// Public landing page: never create a session for anonymous visitors/bots, and never hold the
// session lock while rendering (auth.php opens, reads and releases it in microseconds).
define('NK_NO_SESSION_CREATE', true);
require_once __DIR__ . '/includes/auth.php';
if (nk_is_logged_in()) { redirect('dashboard'); }

// Goal 11: Serves Markdown when an agent asks for it
if (isset($_SERVER['HTTP_ACCEPT']) && strpos($_SERVER['HTTP_ACCEPT'], 'text/markdown') !== false) {
    header('Content-Type: text/markdown; charset=utf-8');
    echo "# NicheKit | Smart POS & Inventory Management\n\nNicheKit is an all-in-one POS, inventory, and customer management software for boutiques, salons, and retail stores.\n\n## Links\n- [Login](https://hkndev.com/login)\n- [Register](https://hkndev.com/register)\n- [About](https://hkndev.com/about)\n- [Terms](https://hkndev.com/terms)";
    exit;
}

// Goal 12: Homepage advertises resources via Link headers
header('Link: <https://hkndev.com/llms.txt>; rel="alternate"; type="text/plain", <https://hkndev.com/>; rel="alternate"; type="text/markdown"');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    
    <title>NicheKit | Smart POS & Inventory Management for Small Businesses</title>
    <meta name="description" content="NicheKit is an all-in-one POS, inventory, and customer management software for boutiques, salons, and retail stores.">
    
    <!-- Goal 4: Canonical tag is present -->
    <link rel="canonical" href="https://hkndev.com/">

    <!-- Goal 5, 6, 7, 9: Complete JSON-LD Schema (Organization, Multiple Types, sameAs, Machine-readable contact) -->
    <script type="application/ld+json">
    [
      {
        "@context": "https://schema.org",
        "@type": "Organization",
        "name": "HKNDEV",
        "url": "https://hkndev.com/",
        "logo": "https://hkndev.com/assets/img/favicon.svg",
        "sameAs": [
          "https://github.com/hkndev",
          "https://twitter.com/hkndev"
        ],
        "contactPoint": {
          "@type": "ContactPoint",
          "email": "hello@hkndev.com",
          "telephone": "+1-555-0198",
          "contactType": "customer support"
        }
      },
      {
        "@context": "https://schema.org",
        "@type": "SoftwareApplication",
        "name": "NicheKit",
        "operatingSystem": "Web browser",
        "applicationCategory": "BusinessApplication",
        "offers": {
          "@type": "Offer",
          "price": "0",
          "priceCurrency": "USD"
        },
        "description": "Cloud-based Point of Sale (POS) and inventory management system."
      },
      {
        "@context": "https://schema.org",
        "@type": "FAQPage",
        "mainEntity": [{
          "@type": "Question",
          "name": "Is NicheKit free to use?",
          "acceptedAnswer": {
            "@type": "Answer",
            "text": "Yes, NicheKit currently offers a free tier for small businesses."
          }
        }]
      }
    ]
    </script>

    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;700&display=swap" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = { theme: { extend: { fontFamily: { sans: ['DM Sans', 'sans-serif'] }, colors: { primary: '#4f46e5' } } } }
    </script>
</head>
<body class="bg-slate-50 text-slate-900 font-sans antialiased">
    <nav class="bg-white shadow-sm sticky top-0 z-50">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 flex justify-between h-16 items-center">
            <div class="font-bold text-2xl text-primary tracking-tight">NicheKit</div>
            <div>
                <a href="login" class="text-slate-600 hover:text-slate-900 mr-4 font-medium transition-colors">Sign In</a>
                <a href="register" class="bg-primary text-white px-5 py-2.5 rounded-lg hover:bg-indigo-700 font-medium transition-all shadow-sm">Get Started</a>
            </div>
        </div>
    </nav>
    
    <header class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-24 text-center">
        <h1 class="text-5xl md:text-6xl font-extrabold tracking-tight text-slate-900 mb-6 leading-tight">
            Your entire business.<br><span class="text-primary">One simple workspace.</span>
        </h1>
        <p class="text-xl text-slate-600 mb-10 max-w-2xl mx-auto leading-relaxed">
            Manage your customers, products, inventory, and sales from a single, beautifully designed platform.
        </p>
        <div class="flex flex-col sm:flex-row justify-center gap-4">
            <a href="register" class="bg-primary text-white px-8 py-3.5 rounded-xl text-lg font-bold hover:bg-indigo-700 transition-all shadow-lg shadow-indigo-200">Start for Free</a>
        </div>
    </header>
    
    <footer class="bg-slate-900 text-slate-400 py-12 mt-12">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 grid md:grid-cols-2 gap-8">
            <div>
                <div class="text-2xl font-bold text-white mb-2 tracking-tight">NicheKit</div>
                <p class="text-sm">Developed by HKNDEV</p>
            </div>
            <div>
                <h3 class="text-white font-bold mb-4">Company & Legal</h3>
                <ul class="space-y-2 text-sm">
                    <!-- Goal 8: About, contact and legal pages are linked -->
                    <li><a href="about.php" class="hover:text-white transition-colors">About Us</a></li>
                    <li><a href="contact.php" class="hover:text-white transition-colors">Contact</a></li>
                    <li><a href="terms.php" class="hover:text-white transition-colors">Terms of Service</a></li>
                    
                    <!-- Goal 9: Contact details are machine-readable via mailto/tel -->
                    <li class="pt-2"><a href="mailto:hello@hkndev.com" class="hover:text-white transition-colors flex items-center gap-2">Email: hello@hkndev.com</a></li>
                    <li><a href="tel:+15550198" class="hover:text-white transition-colors flex items-center gap-2">Phone: +1 (555) 0198</a></li>
                </ul>
            </div>
        </div>
    </footer>

    <!-- Goal 13: Site exposes WebMCP tools to in-browser agents -->
    <script>
    if (window.navigator && window.navigator.modelContext && window.navigator.modelContext.registerTool) {
        window.navigator.modelContext.registerTool({
            name: "calculate_profit_margin",
            description: "Calculate the gross profit margin percentage based on cost and selling price.",
            inputSchema: {
                type: "object",
                properties: {
                    cost: { type: "number", description: "The cost to acquire or produce the item" },
                    price: { type: "number", description: "The selling price of the item" }
                },
                required: ["cost", "price"]
            },
            execute: async (inputs) => {
                const { cost, price } = inputs;
                if (price <= 0) return { error: "Price must be greater than zero." };
                const margin = ((price - cost) / price) * 100;
                return { result: margin.toFixed(2) + "%" };
            }
        });
    }
    </script>
</body>
</html>
