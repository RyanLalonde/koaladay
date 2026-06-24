<?php
/**
 * Koala Day Adoption Centre
 * Single-file PHP web app for creating custom Koalas from trait folders.
 * 
 * DEPLOYMENT:
 * 1. Upload this file (rename to index.php if desired) to your FTP public folder (e.g. public_html).
 * 2. Create a sibling folder named "traits" next to this file.
 * 3. Inside "traits", create these exact subfolders:
 *      background/
 *      body/
 *      clothing/
 *      eyes/
 *      mouth/
 *      accessories/
 * 4. Upload your transparent PNG trait images into the appropriate subfolders.
 *    - All images should ideally be the same dimensions (recommended: 800x800 or 1000x1000 px).
 *    - Filenames become the trait names (e.g. "fluffy-grey.png" shows as "Fluffy Grey").
 * 5. The "creations" folder and "creations.json" are created automatically.
 * 6. Visit the page in browser. Refresh after adding new trait images.
 *
 * FEATURES:
 * - Dynamic trait loading from folders (no HTML editing needed for new images)
 * - Layered live preview with instant toggling
 * - Randomize / Reset / Download PNG (client-side)
 * - Shareable URL with current selection (?background=xxx.png&body=...)
 * - Save creations to server gallery (visible to all visitors)
 * - Click any gallery Koala to load it into the editor
 * - Fully responsive (desktop + mobile)
 * - Styled with Tailwind, koala/nature theme
 * - Links to KoalaDay.org
 *
 * EDITING THE CODE:
 * - Most settings are in the CONFIG section below.
 * - Trait categories and layering order are easy to adjust.
 * - Everything is self-contained in this one file.
 */

// ==================== CONFIG ====================
$traitsDir     = __DIR__ . '/traits';
$creationsDir  = __DIR__ . '/creations';
$creationsJson = __DIR__ . '/creations.json';
$maxGallery    = 30;           // Max items to keep in recent gallery
$canvasSize    = 2048;          // Must match your trait image dimensions (or images will stretch)
$defaultKoalaName = 'Eucalyptus Explorer';

// Ensure creations directory exists and is writable
if (!is_dir($creationsDir)) {
    @mkdir($creationsDir, 0755, true);
}

// ==================== HANDLE SAVE (AJAX) ====================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'save') {
    header('Content-Type: application/json; charset=utf-8');

    $koalaName   = trim($_POST['koala_name'] ?? $defaultKoalaName);
    $adopter     = trim($_POST['adopter'] ?? 'Anonymous Adopter');
    $selections  = json_decode($_POST['selections'] ?? '{}', true);
    $imageDataUrl = $_POST['image_data'] ?? '';

    if (empty($selections) || empty($imageDataUrl)) {
        echo json_encode(['success' => false, 'error' => 'Missing selection or image data']);
        exit;
    }

    // Decode base64 PNG
    if (!preg_match('/^data:image\/png;base64,/', $imageDataUrl)) {
        echo json_encode(['success' => false, 'error' => 'Invalid image format']);
        exit;
    }
    $imgData = base64_decode(substr($imageDataUrl, strlen('data:image/png;base64,')));
    if ($imgData === false) {
        echo json_encode(['success' => false, 'error' => 'Failed to decode image']);
        exit;
    }

    // Generate safe filename
    $safeBase = preg_replace('/[^a-zA-Z0-9_-]/', '', strtolower(substr($koalaName, 0, 30)));
    $filename = 'koala_' . date('Ymd_His') . '_' . substr(md5(uniqid(mt_rand(), true)), 0, 8) . '.png';
    $filepath = $creationsDir . '/' . $filename;

    if (file_put_contents($filepath, $imgData) === false) {
        echo json_encode(['success' => false, 'error' => 'Could not write image file (check permissions)']);
        exit;
    }

    // Build metadata
    $meta = [
        'id'          => uniqid('k', true),
        'filename'    => $filename,
        'koala_name'  => $koalaName,
        'adopter'     => $adopter,
        'selections'  => $selections,
        'created_at'  => date('c'),
        'timestamp'   => time()
    ];

    // Load or create gallery index
    $list = [];
    if (file_exists($creationsJson)) {
        $list = json_decode(file_get_contents($creationsJson), true) ?: [];
    }
    array_unshift($list, $meta);
    // Trim old entries
    if (count($list) > $maxGallery * 2) {
        $list = array_slice($list, 0, $maxGallery * 2);
    }
    file_put_contents($creationsJson, json_encode($list, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

    echo json_encode([
        'success'   => true,
        'filename'  => $filename,
        'message'   => 'Koala adopted successfully!'
    ]);
    exit;
}

// ==================== LOAD TRAITS FROM FOLDERS ====================
function getTraits($category) {
    global $traitsDir;
    $dir = $traitsDir . '/' . $category;
    if (!is_dir($dir)) {
        return [];
    }
    $files = glob($dir . '/*.{png,jpg,jpeg,webp}', GLOB_BRACE);
    if ($files === false) $files = [];

    $traits = [];
    foreach ($files as $file) {
        $basename = basename($file);
        $name = pathinfo($basename, PATHINFO_FILENAME);
        // Make pretty name from filename
        $pretty = ucwords(str_replace(['-', '_'], ' ', $name));
        $traits[] = [
            'file' => $basename,
            'name' => $pretty,
            'path' => 'traits/' . $category . '/' . $basename
        ];
    }
    return $traits;
}

$categories = [
    'background'  => 'Background',
    'body'        => 'Body (Fur Type)',
    'clothing'    => 'Clothing',
    'eyes'        => 'Eyes',
    'mouth'       => 'Mouth',
    'accessories' => 'Accessories',
    'headwear'    => 'Headwear'
];

$allTraits = [];
foreach (array_keys($categories) as $cat) {
    $allTraits[$cat] = getTraits($cat);
}

// Load recent gallery creations
$recentCreations = [];
if (file_exists($creationsJson)) {
    $all = json_decode(file_get_contents($creationsJson), true) ?: [];
    $recentCreations = array_slice($all, 0, $maxGallery);
}

// Layer order for compositing (bottom to top)
$layerOrder = ['background', 'body', 'clothing', 'eyes', 'headwear', 'accessories', 'mouth'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=0.8">
    <title>Koala Day • Adoption Centre • Create Your Koala</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600&amp;family=Playfair+Display:wght@700&amp;display=swap');
        
        :root {
            --emerald: #10b981;
        }
        
        body {
            font-family: 'Inter', system_ui, sans-serif;
        }
        
        .heading-serif {
            font-family: 'Playfair Display', Georgia, serif;
            font-weight: 700;
        }

        .koala-preview {
            box-shadow: 0 25px 50px -12px rgb(0 0 0 / 0.25),
                        0 10px 10px -6px rgb(0 0 0 / 0.1);
            background: linear-gradient(145deg, #f8fafc 0%, #e0e7ff 100%);
        }

        .trait-card {
            transition: all 0.2s cubic-bezier(0.4, 0, 0.2, 1);
        }
        
        .trait-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 15px -3px rgb(16 185 129 / 0.1), 0 4px 6px -4px rgb(16 185 129 / 0.1);
        }
        
        .trait-card.active {
            ring: 3px solid #10b981;
            transform: scale(1.03);
        }

        .layer-img {
            image-rendering: crisp-edges;
        }

        .gallery-card {
            transition: transform 0.2s ease, box-shadow 0.2s ease;
        }
        
        .gallery-card:hover {
            transform: translateY(-4px);
            box-shadow: 0 20px 25px -5px rgb(0 0 0 / 0.1), 0 8px 10px -6px rgb(0 0 0 / 0.1);
        }

        .section-header {
            font-size: 1.1rem;
            letter-spacing: -.025em;
        }

        .koala-bg {
            background-image: 
                radial-gradient(circle at 25% 20%, rgba(16,185,129,0.06) 0%, transparent 50%),
                radial-gradient(circle at 75% 80%, rgba(52,211,153,0.05) 0%, transparent 50%);
        }

        .nav-active {
            color: #10b981;
            font-weight: 600;
        }

        .trait-grid {
            scrollbar-width: thin;
            scrollbar-color: #d1fae5 #f0fdf4;
        }

        .mini-koala {
            image-rendering: crisp-edges;
        }
    </style>
</head>
<body class="bg-slate-50 text-slate-800">
    <!-- NAV -->
    <nav class="bg-white border-b border-emerald-100 sticky top-0 z-50">
        <div class="max-w-7xl mx-auto px-6">
            <div class="flex items-center justify-between h-16">
                <div class="flex items-center gap-x-3">
                    <div class="w-10 h-10 bg-emerald-600 rounded-2xl flex items-center justify-center text-white text-3xl shadow-inner">🐨</div>
                    <div>
                        <span class="font-bold text-2xl tracking-tighter">Koala Day</span>
                        <span class="font-semibold text-emerald-600">Adoption Centre</span>
                    </div>
                </div>
                
                <div class="flex items-center gap-x-2 text-sm">
                    <a href="#creator" 
                       class="hidden md:flex items-center gap-x-2 px-4 py-2 rounded-3xl hover:bg-emerald-50 text-emerald-700 font-medium transition-colors">
                        <i class="fa-solid fa-palette w-4"></i>
                        <span>Create</span>
                    </a>
                    <a href="#gallery" 
                       class="hidden md:flex items-center gap-x-2 px-4 py-2 rounded-3xl hover:bg-emerald-50 text-emerald-700 font-medium transition-colors">
                        <i class="fa-solid fa-images w-4"></i>
                        <span>Recent Adoptions</span>
                    </a>
                    <a href="https://KoalaDay.org" target="_blank" rel="noopener"
                       class="flex items-center gap-x-2 px-5 py-2 bg-emerald-600 hover:bg-emerald-700 transition-colors text-white text-sm font-semibold rounded-3xl">
                        <span>Official Site</span>
                        <i class="fa-solid fa-external-link-alt text-xs"></i>
                    </a>
                </div>
            </div>
        </div>
    </nav>

    <!-- HERO / INTRO -->
    <div class="max-w-5xl mx-auto px-6 pt-10 pb-8 text-center">
        <div class="inline-flex items-center gap-x-2 bg-emerald-100 text-emerald-700 px-4 py-1 rounded-3xl text-xs font-semibold tracking-[1px] mb-4">
            <i class="fa-solid fa-leaf"></i>
            <span>PART OF THE KOALA DAY ECOSYSTEM</span>
        </div>
        
        <h1 class="text-6xl md:text-7xl font-bold tracking-tighter heading-serif text-emerald-950">Create Your<br>Perfect Koala</h1>
        <p class="mt-4 max-w-md mx-auto text-lg text-slate-600">Mix &amp; match traits to design a unique companion.<br>Adopt it or add it to the shared gallery to help collect &amp; protect koalas.</p>
        
        <div class="flex items-center justify-center gap-x-3 mt-6">
            <a href="#creator" 
               class="inline-flex items-center justify-center gap-x-2 px-8 h-12 bg-emerald-600 hover:bg-emerald-700 active:bg-emerald-800 transition-all text-white font-semibold rounded-3xl text-sm shadow-lg shadow-emerald-600/30">
                <span>Start Creating</span>
                <i class="fa-solid fa-arrow-right"></i>
            </a>
            <a href="#gallery" 
               class="inline-flex items-center justify-center gap-x-2 px-6 h-12 border border-emerald-200 hover:bg-white transition-colors font-medium rounded-3xl text-sm">
                Browse Recent Adoptions
            </a>
        </div>
        
        <div class="mt-4 text-xs text-emerald-600 flex items-center justify-center gap-x-1.5">
            <i class="fa-solid fa-globe"></i>
            <span>10% of Koala Day proceeds support real koala conservation</span>
        </div>
    </div>

    <!-- MAIN CREATOR -->
    <div id="creator" class="max-w-7xl mx-auto px-6 pb-16">
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-8">
            
            <!-- PREVIEW PANE -->
            <div class="lg:col-span-7">
                <div class="sticky top-20">
                    <div class="flex items-end justify-between mb-3 px-1">
                        <div>
                            <h2 class="section-header font-semibold flex items-center gap-x-2 text-emerald-950">
                                <i class="fa-solid fa-eye text-emerald-500"></i>
                                <span>Live Preview</span>
                            </h2>
                            <p class="text-xs text-slate-500">Your koala updates instantly as you choose traits</p>
                        </div>
                        
                        <div class="flex items-center gap-x-2">
                            <button onclick="randomizeKoala()" 
                                    class="flex items-center gap-x-2 text-xs font-medium px-4 h-9 rounded-3xl bg-amber-100 hover:bg-amber-200 active:bg-amber-300 text-amber-700 transition-colors">
                                <i class="fa-solid fa-dice"></i>
                                <span class="hidden sm:inline">Randomize</span>
                            </button>
                            <button onclick="resetKoala()" 
                                    class="flex items-center gap-x-2 text-xs font-medium px-4 h-9 rounded-3xl bg-slate-200 hover:bg-slate-300 active:bg-slate-400 transition-colors">
                                <i class="fa-solid fa-undo"></i>
                                <span class="hidden sm:inline">Reset</span>
                            </button>
                        </div>
                    </div>

                    <!-- PREVIEW CONTAINER -->
                    <div id="preview-container"
                         class="koala-preview relative mx-auto w-full max-w-[520px] aspect-square rounded-3xl border-[14px] border-emerald-900 overflow-hidden shadow-2xl"
                         style="box-shadow: 0 25px 50px -12px rgb(16 185 129 / 0.15), 0 10px 10px -6px rgb(16 185 129 / 0.1), inset 0 1px 0 rgba(255,255,255,0.6);">
                        <!-- Layers populated by JavaScript -->
                    </div>

                    <!-- Current Selection Summary -->
                    <div id="selection-summary"
                         class="mt-4 px-4 py-3 bg-white border border-emerald-100 rounded-2xl text-xs flex flex-wrap gap-x-3 gap-y-1 text-emerald-700 font-medium justify-center">
                        <!-- Populated dynamically -->
                    </div>

                    <!-- Action Buttons -->
                    <div class="mt-4 flex flex-wrap justify-center gap-3">
                        <button onclick="downloadKoala()"
                                class="flex-1 sm:flex-none items-center justify-center gap-x-2 px-6 h-11 bg-emerald-600 hover:bg-emerald-700 active:bg-emerald-800 transition-all text-white font-semibold rounded-3xl text-sm flex shadow">
                            <i class="fa-solid fa-download mr-2"></i>
                            <span>Download PNG</span>
                        </button>
                        
                        <button onclick="copyShareLink()"
                                class="flex-1 sm:flex-none items-center justify-center gap-x-2 px-6 h-11 border border-emerald-200 hover:bg-emerald-50 active:bg-emerald-100 transition-colors font-semibold rounded-3xl text-sm flex text-emerald-700">
                            <i class="fa-solid fa-link mr-2"></i>
                            <span>Copy Share Link</span>
                        </button>
                    </div>
                </div>
            </div>

            <!-- CONTROLS / CUSTOMIZER -->
            <div class="lg:col-span-5">
                <div class="bg-white border border-emerald-100 shadow-xl shadow-emerald-900/5 rounded-3xl p-6">
                    <div class="flex items-center justify-between mb-5">
                        <h3 class="section-header font-semibold text-emerald-950 flex items-center gap-x-2">
                            <i class="fa-solid fa-sliders-h text-emerald-500"></i>
                            <span>Customize Traits</span>
                        </h3>
                        <div class="text-[10px] px-3 py-1 bg-emerald-100 text-emerald-700 rounded-2xl font-mono tracking-wider">FOLDER POWERED</div>
                    </div>

                    <!-- CATEGORY ACCORDIONS -->
                    <?php foreach ($categories as $catKey => $catLabel): ?>
                        <div class="mb-3 border border-emerald-100 rounded-2xl overflow-hidden bg-white">
                            <!-- Category Header -->
                            <div onclick="toggleCategory('<?= $catKey ?>')"
                                 class="flex items-center justify-between px-4 py-[13px] cursor-pointer hover:bg-emerald-50 transition-colors bg-emerald-50/60">
                                <div class="flex items-center gap-x-3">
                                    <span class="font-semibold text-emerald-900"><?= htmlspecialchars($catLabel) ?></span>
                                    <span id="current-<?= $catKey ?>" 
                                          class="text-emerald-600 text-xs font-medium px-2.5 py-0.5 bg-white rounded-xl border border-emerald-200">
                                        —
                                    </span>
                                </div>
                                <i class="fa-solid fa-chevron-down text-emerald-400 transition-transform" id="arrow-<?= $catKey ?>"></i>
                            </div>
                            
                            <!-- Options Grid (populated by JS) -->
                            <div id="options-<?= $catKey ?>" class="hidden p-4 bg-white trait-grid max-h-none overflow-visible grid grid-cols-3 sm:grid-cols-4 gap-3">
                                <!-- JS injected trait cards -->
                            </div>
                        </div>
                    <?php endforeach; ?>

                    <!-- ADOPT / SAVE SECTION -->
                    <div class="mt-7 pt-6 border-t border-emerald-100">
                        <h4 class="font-semibold text-emerald-950 mb-3 flex items-center gap-x-2 text-sm">
                            <i class="fa-solid fa-heart text-red-400"></i>
                            <span>Adopt &amp; Share Your Koala</span>
                        </h4>
                        
                        <div class="space-y-3">
                            <div>
                                <label class="text-xs font-medium text-emerald-700 block mb-1.5">Koala Name</label>
                                <input id="koala-name" type="text" value="<?= htmlspecialchars($defaultKoalaName) ?>"
                                       class="w-full px-4 py-2.5 text-sm border border-emerald-200 focus:border-emerald-400 rounded-2xl outline-none">
                            </div>
                            <div>
                                <label class="text-xs font-medium text-emerald-700 block mb-1.5">Adopter Name</label>
                                <input id="adopter-name" type="text" placeholder="Your name (or leave blank for Anonymous)"
                                       class="w-full px-4 py-2.5 text-sm border border-emerald-200 focus:border-emerald-400 rounded-2xl outline-none">
                            </div>
                            
                            <button onclick="saveToGallery()"
                                    class="w-full h-12 flex items-center justify-center gap-x-2 bg-gradient-to-r from-emerald-600 to-teal-600 hover:from-emerald-700 hover:to-teal-700 active:brightness-95 transition-all text-white font-bold rounded-3xl text-sm shadow-lg shadow-emerald-600/30">
                                <i class="fa-solid fa-globe mr-2"></i>
                                <span>SAVE TO ADOPTION GALLERY</span>
                            </button>
                            
                            <p class="text-center text-[10px] text-emerald-600/70">Your creation will appear in the Recent Adoptions gallery for everyone to see and load.</p>
                        </div>
                    </div>
                </div>
                
                <!-- Help / Tip -->
                <div class="mt-4 px-1 text-xs text-emerald-600/80 flex items-start gap-x-2">
                    <i class="fa-solid fa-info-circle mt-0.5"></i>
                    <span><strong>Tip:</strong> Add new traits by uploading PNGs to the <code class="font-mono bg-emerald-100 px-1 rounded">traits/</code> subfolders via FTP. Refresh the page.</span>
                </div>
            </div>
        </div>
    </div>

    <!-- GALLERY / RECENT ADOPTIONS -->
    <div id="gallery" class="bg-emerald-950 text-white py-14">
        <div class="max-w-7xl mx-auto px-6">
            <div class="flex items-end justify-between mb-8">
                <div>
                    <h2 class="text-4xl font-bold tracking-tighter heading-serif">Recent Adoptions</h2>
                    <p class="text-emerald-300 mt-1">Koalas created and shared by the community • Click any to load it</p>
                </div>
                <a href="#creator" class="hidden md:block text-sm px-5 py-2 border border-emerald-700 hover:bg-emerald-900 rounded-3xl transition-colors">Create Your Own →</a>
            </div>

            <?php if (empty($recentCreations)): ?>
                <div class="bg-emerald-900/60 border border-emerald-700 rounded-3xl p-10 text-center">
                    <div class="mx-auto w-16 h-16 bg-emerald-800 rounded-2xl flex items-center justify-center mb-4">
                        <i class="fa-solid fa-images text-3xl text-emerald-400"></i>
                    </div>
                    <h3 class="font-semibold text-xl">No adoptions yet</h3>
                    <p class="text-emerald-300 mt-1 max-w-xs mx-auto">Be the first to create and save a koala to the gallery!</p>
                </div>
            <?php else: ?>
                <div id="gallery-grid" class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-5 xl:grid-cols-6 gap-4">
                    <?php foreach ($recentCreations as $creation): ?>
                        <?php 
                            $selJson = htmlspecialchars(json_encode($creation['selections']), ENT_QUOTES, 'UTF-8');
                            $timeAgo = date('M j • H:i', $creation['timestamp']);
                        ?>
                        <div onclick='loadCreationFromData(<?= $selJson ?>, this)'
                             class="gallery-card group bg-emerald-900 border border-emerald-700 rounded-3xl overflow-hidden cursor-pointer">
                            
                            <div class="aspect-square bg-emerald-950 relative">
                                <img src="creations/<?= htmlspecialchars($creation['filename']) ?>" 
                                     class="mini-koala w-full h-full object-contain p-3" 
                                     alt="<?= htmlspecialchars($creation['koala_name']) ?>"
                                     loading="lazy">
                                <div class="absolute top-3 right-3 bg-black/60 text-white text-[10px] px-2 py-px rounded-xl font-mono tracking-wider">
                                    <?= $timeAgo ?>
                                </div>
                            </div>
                            
                            <div class="px-4 py-3.5">
                                <div class="font-semibold text-emerald-100 truncate"><?= htmlspecialchars($creation['koala_name']) ?></div>
                                <div class="text-xs text-emerald-400">by <?= htmlspecialchars($creation['adopter']) ?></div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
            
            <div class="text-center mt-8">
                <p class="text-xs text-emerald-400">New creations appear here automatically. Share your Koala with friends using the Copy Share Link button.</p>
            </div>
        </div>
    </div>

    <!-- FOOTER -->
    <footer class="bg-white border-t border-emerald-100 py-8">
        <div class="max-w-7xl mx-auto px-6 text-center text-xs text-emerald-600">
            <p>Made with ❤️ for koalas • Part of the <a href="https://KoalaDay.org" class="underline hover:text-emerald-700">Koala Day</a> conservation project (10% to protect real koalas)</p>
            <p class="mt-1 opacity-60">Upload trait images via FTP • No database required • Fully self-contained</p>
        </div>
    </footer>

    <!-- Toast container -->
    <div id="toast-container" class="fixed bottom-5 right-5 z-[100] flex flex-col gap-2"></div>

    <script>
        // ==================== TAILWIND CONFIG ====================
        function initTailwind() {
            document.documentElement.style.setProperty('--accent', '#10b981');
        }

        // ==================== GLOBAL STATE ====================
        let currentTraits = {};
        let traitsData = <?= json_encode($allTraits, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
        const layerOrder = <?= json_encode($layerOrder) ?>;
        const canvasSize = <?= (int)$canvasSize ?>;

        // ==================== PREVIEW LAYERS ====================
        function createPreviewLayers() {
            const container = document.getElementById('preview-container');
            container.innerHTML = '';
            
            layerOrder.forEach((cat, index) => {
                const img = document.createElement('img');
                img.id = `layer-${cat}`;
                img.className = `layer-img absolute inset-0 w-full h-full object-contain pointer-events-none transition-all duration-200`;
                img.style.zIndex = index + 1;
                img.style.opacity = '1';
                img.alt = cat;
                container.appendChild(img);
            });
        }

        // ==================== POPULATE TRAIT OPTIONS ====================
        function populateOptions(category) {
            const container = document.getElementById(`options-${category}`);
            if (!container) return;
            
            container.innerHTML = '';
            const list = traitsData[category] || [];
            
            if (list.length === 0) {
                container.innerHTML = `
                    <div class="col-span-full px-3 py-6 text-center">
                        <p class="text-xs text-emerald-600">No images found in <span class="font-mono">traits/${category}/</span></p>
                        <p class="text-[10px] text-emerald-500 mt-1">Upload transparent PNGs via FTP then refresh</p>
                    </div>
                `;
                return;
            }
            
            list.forEach(trait => {
                const card = document.createElement('div');
                card.className = `trait-card group relative aspect-square bg-emerald-50 border border-emerald-100 rounded-2xl overflow-hidden cursor-pointer active:scale-[0.985]`;
                card.dataset.cat = category;
                card.dataset.file = trait.file;
                
                card.innerHTML = `
                    <img src="${trait.path}" 
                         class="w-full h-full object-contain p-2 transition-transform group-hover:scale-105" 
                         alt="${trait.name}" loading="lazy">
                    <div class="absolute bottom-0 left-0 right-0 bg-gradient-to-t from-emerald-950/90 via-emerald-950/70 to-transparent px-2 py-1.5">
                        <p class="text-white text-[10px] font-medium text-center leading-none truncate px-0.5">${trait.name}</p>
                    </div>
                `;
                
                card.onclick = () => {
                    selectTrait(category, trait.file);
                    // Keep accordion open so user can browse more
                };
                
                container.appendChild(card);
            });
        }

        // ==================== SELECT / UPDATE TRAIT ====================
        function selectTrait(category, filename) {
            if (!traitsData[category]) return;
            
            currentTraits[category] = filename;
            
            // Update preview layer
            const layer = document.getElementById(`layer-${category}`);
            if (layer) {
                layer.src = `traits/${category}/${filename}`;
                layer.style.display = 'block';
            }
            
            // Update current label
            const label = document.getElementById(`current-${category}`);
            if (label) {
                const info = traitsData[category].find(t => t.file === filename);
                label.textContent = info ? info.name : filename.replace(/\.[^/.]+$/, "");
            }
            
            // Highlight active card
            highlightActiveCard(category, filename);
            
            // Update summary bar
            updateSelectionSummary();
            
            // Persist to localStorage
            localStorage.setItem('koalaCurrentTraits', JSON.stringify(currentTraits));
            
            // Update URL (optional, non-reloading)
            updateURLParams();
        }

        function highlightActiveCard(category, filename) {
            // Remove active from all cards in this category
            document.querySelectorAll(`#options-${category} .trait-card`).forEach(card => {
                card.classList.remove('!border-emerald-500', 'ring-2', 'ring-emerald-400', 'ring-offset-2');
                card.style.boxShadow = '';
            });
            
            // Add to matching card
            const activeCard = document.querySelector(`#options-${category} .trait-card[data-file="${filename}"]`);
            if (activeCard) {
                activeCard.classList.add('!border-emerald-500', 'ring-2', 'ring-emerald-400', 'ring-offset-2');
                activeCard.style.boxShadow = '0 0 0 3px rgba(16, 185, 129, 0.15)';
            }
        }

        function updateSelectionSummary() {
            const container = document.getElementById('selection-summary');
            if (!container) return;
            
            let html = '';
            const order = ['background', 'body', 'clothing', 'eyes', 'mouth', 'accessories'];
            
            order.forEach(cat => {
                if (!currentTraits[cat]) return;
                const info = traitsData[cat] ? traitsData[cat].find(t => t.file === currentTraits[cat]) : null;
                const display = info ? info.name : currentTraits[cat];
                const short = display.length > 18 ? display.substring(0, 16) + '…' : display;
                
                html += `
                    <div class="flex items-center gap-x-1.5 px-3 py-1 bg-emerald-50 border border-emerald-100 rounded-2xl text-xs">
                        <span class="font-mono text-emerald-500 text-[9px]">${cat.toUpperCase().slice(0,3)}</span>
                        <span class="font-medium text-emerald-800">${short}</span>
                    </div>
                `;
            });
            
            container.innerHTML = html || '<span class="text-emerald-400 px-2">Select traits to begin</span>';
        }

        // ==================== ACCORDION TOGGLE ====================
        function toggleCategory(cat) {
            const options = document.getElementById(`options-${cat}`);
            const arrow = document.getElementById(`arrow-${cat}`);
            
            if (!options || !arrow) return;
            
            const isHidden = options.classList.contains('hidden');
            
            // Close all other accordions (optional - comment out for multi-open)
            document.querySelectorAll('[id^="options-"]').forEach(el => {
                if (el.id !== `options-${cat}`) el.classList.add('hidden');
            });
            document.querySelectorAll('[id^="arrow-"]').forEach(el => {
                if (el.id !== `arrow-${cat}`) el.style.transform = '';
            });
            
            if (isHidden) {
                options.classList.remove('hidden');
                arrow.style.transform = 'rotate(180deg)';
            } else {
                options.classList.add('hidden');
                arrow.style.transform = '';
            }
        }

        // ==================== INITIALIZE DEFAULTS ====================
        function initDefaults() {
            let hasAny = false;
            
            layerOrder.forEach(cat => {
                if (traitsData[cat] && traitsData[cat].length > 0) {
                    const first = traitsData[cat][0];
                    selectTrait(cat, first.file);
                    hasAny = true;
                } else {
                    // Hide layer if no traits
                    const layer = document.getElementById(`layer-${cat}`);
                    if (layer) layer.style.display = 'none';
                }
            });
            
            if (!hasAny) {
                document.getElementById('selection-summary').innerHTML = 
                    '<span class="text-amber-600 px-3">Upload trait images to the folders to get started</span>';
            }
        }

        // ==================== RESTORE FROM LOCALSTORAGE + URL ====================
        function restoreState() {
            // Priority 1: URL parameters (for shared links)
            const params = new URLSearchParams(window.location.search);
            let restoredFromURL = false;
            
            layerOrder.forEach(cat => {
                if (params.has(cat)) {
                    const file = params.get(cat);
                    if (traitsData[cat] && traitsData[cat].some(t => t.file === file)) {
                        selectTrait(cat, file);
                        restoredFromURL = true;
                    }
                }
            });
            
            if (restoredFromURL) {
                showToast('Loaded shared Koala from link ✨', 2200);
                return;
            }
            
            // Priority 2: localStorage
            const saved = localStorage.getItem('koalaCurrentTraits');
            if (saved) {
                try {
                    const parsed = JSON.parse(saved);
                    let restoredAny = false;
                    
                    Object.entries(parsed).forEach(([cat, file]) => {
                        if (traitsData[cat] && traitsData[cat].some(t => t.file === file)) {
                            selectTrait(cat, file);
                            restoredAny = true;
                        }
                    });
                    
                    if (restoredAny) {
                        // Show subtle indicator
                        setTimeout(() => {
                            const summary = document.getElementById('selection-summary');
                            if (summary) summary.style.transition = 'all 0.3s';
                        }, 800);
                        return;
                    }
                } catch (e) {}
            }
            
            // Fallback: first item of each category
            initDefaults();
        }

        // ==================== UPDATE URL (for shareable links) ====================
        function updateURLParams() {
            const params = new URLSearchParams();
            Object.entries(currentTraits).forEach(([cat, file]) => {
                params.set(cat, file);
            });
            
            const newUrl = window.location.pathname + '?' + params.toString();
            // Use replaceState so back button isn't polluted
            window.history.replaceState({}, '', newUrl);
        }

        function copyShareLink() {
            const params = new URLSearchParams();
            Object.entries(currentTraits).forEach(([cat, file]) => {
                params.set(cat, file);
            });
            
            const url = window.location.origin + window.location.pathname + '?' + params.toString();
            
            navigator.clipboard.writeText(url).then(() => {
                showToast('Shareable link copied to clipboard! 🎉');
            }).catch(() => {
                // Fallback
                prompt('Copy this link:', url);
            });
        }

        // ==================== RANDOMIZE ====================
        function randomizeKoala() {
            layerOrder.forEach(cat => {
                if (traitsData[cat] && traitsData[cat].length > 0) {
                    const randomIndex = Math.floor(Math.random() * traitsData[cat].length);
                    const randomTrait = traitsData[cat][randomIndex];
                    selectTrait(cat, randomTrait.file);
                }
            });
            
            // Fun feedback
            const preview = document.getElementById('preview-container');
            preview.style.transition = 'transform 0.15s';
            preview.style.transform = 'scale(0.985)';
            setTimeout(() => {
                preview.style.transform = 'scale(1)';
            }, 150);
            
            showToast('Random Koala generated! 🎲');
        }

        // ==================== RESET ====================
        function resetKoala() {
            // Clear localStorage
            localStorage.removeItem('koalaCurrentTraits');
            
            // Reset to first of each
            layerOrder.forEach(cat => {
                if (traitsData[cat] && traitsData[cat].length > 0) {
                    const first = traitsData[cat][0];
                    selectTrait(cat, first.file);
                }
            });
            
            // Clear name fields
            const nameInput = document.getElementById('koala-name');
            if (nameInput) nameInput.value = '<?= addslashes($defaultKoalaName) ?>';
            
            const adopterInput = document.getElementById('adopter-name');
            if (adopterInput) adopterInput.value = '';
            
            showToast('Koala reset to defaults');
        }

        // ==================== DOWNLOAD PNG (CLIENT) ====================
        async function generateCompositeImage() {
            return new Promise(async (resolve) => {
                const canvas = document.createElement('canvas');
                canvas.width = canvasSize;
                canvas.height = canvasSize;
                const ctx = canvas.getContext('2d', { alpha: true });
                ctx.clearRect(0, 0, canvasSize, canvasSize);
                
                for (const cat of layerOrder) {
                    const filename = currentTraits[cat];
                    if (!filename) continue;
                    
                    const img = new Image();
                    img.crossOrigin = "anonymous";
                    
                    await new Promise((res) => {
                        img.onload = () => {
                            ctx.drawImage(img, 0, 0, canvasSize, canvasSize);
                            res();
                        };
                        img.onerror = () => {
                            console.warn(`Could not load trait: ${cat}/${filename}`);
                            res();
                        };
                        img.src = `traits/${cat}/${filename}`;
                    });
                }
                
                resolve(canvas.toDataURL('image/png'));
            });
        }

        async function downloadKoala() {
            const dataUrl = await generateCompositeImage();
            const link = document.createElement('a');
            
            const nameInput = document.getElementById('koala-name');
            const safeName = (nameInput && nameInput.value.trim()) 
                ? nameInput.value.trim().replace(/[^a-z0-9]/gi, '_').toLowerCase() 
                : 'my-koala';
            
            link.download = `${safeName}.png`;
            link.href = dataUrl;
            link.click();
            
            showToast('PNG downloaded! 🐨');
        }

        // ==================== SAVE TO SERVER GALLERY ====================
        async function saveToGallery() {
            const nameInput = document.getElementById('koala-name');
            const adopterInput = document.getElementById('adopter-name');
            
            const koalaName = (nameInput && nameInput.value.trim()) ? nameInput.value.trim() : '<?= addslashes($defaultKoalaName) ?>';
            const adopter = (adopterInput && adopterInput.value.trim()) ? adopterInput.value.trim() : 'Anonymous Adopter';
            
            if (Object.keys(currentTraits).length === 0) {
                showToast('Please select some traits first!', 2500);
                return;
            }
            
            // Show loading state on button
            const btns = document.querySelectorAll('button');
            // We can find the specific button but for simplicity just proceed
            
            try {
                const dataUrl = await generateCompositeImage();
                
                const formData = new URLSearchParams();
                formData.append('action', 'save');
                formData.append('koala_name', koalaName);
                formData.append('adopter', adopter);
                formData.append('selections', JSON.stringify(currentTraits));
                formData.append('image_data', dataUrl);
                
                const response = await fetch(window.location.pathname, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: formData
                });
                
                const result = await response.json();
                
                if (result.success) {
                    showToast(`🎉 ${koalaName} has been adopted and added to the gallery!`, 4200);
                    
                    // Prepend new card to gallery without reload
                    prependGalleryCard(result.filename, koalaName, adopter, currentTraits);
                    
                    // Optional: clear name fields for next creation
                    if (nameInput) nameInput.value = '<?= addslashes($defaultKoalaName) ?>';
                    if (adopterInput) adopterInput.value = '';
                } else {
                    showToast('Error saving: ' + (result.error || 'Unknown error'), 4000);
                }
            } catch (err) {
                console.error(err);
                showToast('Failed to save to gallery. Check console or server permissions.', 4000);
            }
        }

        function prependGalleryCard(filename, koalaName, adopter, selections) {
            const grid = document.getElementById('gallery-grid');
            if (!grid) return;
            
            const card = document.createElement('div');
            card.className = `gallery-card group bg-emerald-900 border border-emerald-700 rounded-3xl overflow-hidden cursor-pointer ring-2 ring-offset-2 ring-offset-emerald-950 ring-emerald-400`;
            card.dataset.selections = JSON.stringify(selections);
            
            const now = new Date();
            const timeStr = now.toLocaleTimeString([], {hour: '2-digit', minute:'2-digit'});
            
            card.innerHTML = `
                <div class="aspect-square bg-emerald-950 relative">
                    <img src="creations/${filename}" class="mini-koala w-full h-full object-contain p-3" alt="${koalaName}">
                    <div class="absolute top-3 right-3 bg-black/70 text-white text-[10px] px-2.5 py-px rounded-2xl font-mono tracking-wider">Just now</div>
                </div>
                <div class="px-4 py-3.5">
                    <div class="font-semibold text-emerald-100 truncate">${koalaName}</div>
                    <div class="text-xs text-emerald-400">by ${adopter}</div>
                </div>
            `;
            
            card.onclick = () => loadCreationFromData(selections, card);
            
            // Insert at top
            if (grid.firstChild) {
                grid.insertBefore(card, grid.firstChild);
            } else {
                grid.appendChild(card);
            }
            
            // Remove ring after a moment
            setTimeout(() => {
                card.classList.remove('ring-2', 'ring-offset-2', 'ring-offset-emerald-950', 'ring-emerald-400');
            }, 2200);
            
            // Keep gallery from growing too large in DOM
            if (grid.children.length > 36) {
                grid.removeChild(grid.lastChild);
            }
        }

        // ==================== LOAD FROM GALLERY ====================
        function loadCreationFromData(selections, cardElement) {
            if (!selections || typeof selections !== 'object') return;
            
            // Deselect visual active states
            document.querySelectorAll('.trait-card').forEach(c => {
                c.classList.remove('!border-emerald-500', 'ring-2', 'ring-emerald-400', 'ring-offset-2');
                c.style.boxShadow = '';
            });
            
            // Apply selections
            let loadedCount = 0;
            Object.entries(selections).forEach(([cat, file]) => {
                if (traitsData[cat] && traitsData[cat].some(t => t.file === file)) {
                    selectTrait(cat, file);
                    loadedCount++;
                }
            });
            
            // Scroll to preview
            const preview = document.getElementById('preview-container');
            preview.scrollIntoView({ behavior: 'smooth', block: 'center' });
            
            // Brief highlight on preview
            setTimeout(() => {
                preview.style.boxShadow = '0 0 0 6px rgba(16, 185, 129, 0.3)';
                setTimeout(() => {
                    preview.style.boxShadow = '0 25px 50px -12px rgb(16 185 129 / 0.15), 0 10px 10px -6px rgb(16 185 129 / 0.1), inset 0 1px 0 rgba(255,255,255,0.6)';
                }, 900);
            }, 300);
            
            if (loadedCount > 0) {
                showToast('Koala loaded from gallery! You can edit or download it.', 2600);
            }
        }

        // ==================== TOAST NOTIFICATIONS ====================
        function showToast(message, duration = 3200) {
            const container = document.getElementById('toast-container');
            
            const toast = document.createElement('div');
            toast.className = `flex items-center gap-x-3 bg-emerald-900 text-emerald-100 px-5 py-3 rounded-2xl shadow-xl border border-emerald-700 text-sm max-w-xs`;
            toast.innerHTML = `
                <div class="flex-1">${message}</div>
                <button class="text-emerald-300 hover:text-white ml-2">×</button>
            `;
            
            const closeBtn = toast.querySelector('button');
            closeBtn.onclick = () => {
                toast.style.transition = 'all 0.2s';
                toast.style.opacity = '0';
                setTimeout(() => toast.remove(), 180);
            };
            
            container.appendChild(toast);
            
            // Auto dismiss
            setTimeout(() => {
                if (toast.parentNode) {
                    toast.style.transition = 'all 0.25s ease';
                    toast.style.opacity = '0';
                    setTimeout(() => {
                        if (toast.parentNode) toast.parentNode.removeChild(toast);
                    }, 200);
                }
            }, duration);
        }

        // ==================== INITIALIZATION ====================
        function initializeApp() {
            initTailwind();
            
            // 1. Create preview layers
            createPreviewLayers();
            
            // 2. Populate all option grids
            Object.keys(traitsData).forEach(cat => {
                populateOptions(cat);
            });
            
            // 3. Restore previous state or defaults
            restoreState();
            
            // 4. Open first category accordion by default (for convenience)
            setTimeout(() => {
                const firstCat = layerOrder[0];
                const firstOptions = document.getElementById(`options-${firstCat}`);
                const firstArrow = document.getElementById(`arrow-${firstCat}`);
                if (firstOptions && firstOptions.classList.contains('hidden')) {
                    firstOptions.classList.remove('hidden');
                    if (firstArrow) firstArrow.style.transform = 'rotate(180deg)';
                }
            }, 650);
            
            // 5. Keyboard shortcuts hint (subtle)
            document.addEventListener('keydown', function(e) {
                if (e.key.toLowerCase() === '?' && document.activeElement.tagName === 'BODY') {
                    e.preventDefault();
                    showToast('Shortcuts: R = Randomize • Esc = Reset selections', 2800);
                }
                if (e.key.toLowerCase() === 'r' && document.activeElement.tagName === 'BODY') {
                    e.preventDefault();
                    randomizeKoala();
                }
            });
            
            // 6. Welcome toast on first visit (optional)
            if (!localStorage.getItem('koalaVisited')) {
                setTimeout(() => {
                    // showToast('Welcome! Upload your trait PNGs to the folders to customize.', 5200);
                    localStorage.setItem('koalaVisited', 'true');
                }, 4200);
            }
            
            // Make sure initial summary is correct
            setTimeout(updateSelectionSummary, 300);
            
            // Easter egg: click logo to randomize
            const logo = document.querySelector('nav .fa-solid');
            if (logo) {
                logo.parentElement.onclick = () => randomizeKoala();
            }
            
            console.log('%c[Koala Day] Adoption Centre initialized successfully. Trait folders are dynamically read.', 'color:#166534');
        }

        // Boot the app
        window.onload = initializeApp;
    </script>
</body>
</html>