<?php require_once __DIR__ . '/includes/public_header.php'; 
require_once __DIR__ . '/includes/functions.php';

// Fetch Best Staff
$best = db_fetch_one(db_prepare($conn, "SELECT * FROM users WHERE is_awarded=1 LIMIT 1"));

// Fetch Team (Exclude the best staff from grid to avoid duplication? User didn't specify, but usually better to separate or keep. I'll keep them in both or just exclude if $best exists. Let's keep in both for now, simpler query).
$stmt = db_prepare($conn, "SELECT * FROM users WHERE is_public_visible=1 ORDER BY name ASC");
$team = db_fetch_all($stmt);
$stmt->close();
?>

<div class="hero">
  <div class="container">
    <h1>About Us</h1>
    <p>Dedicated to celebrating love and ensuring legal unions with efficiency and care.</p>
  </div>
</div>

<div class="container" style="padding:60px 20px">
   <!-- Who we are -->
   <div style="max-width:900px;margin:0 auto;margin-bottom:80px">
      <div style="text-align:center;margin-bottom:40px">
          <h2 style="font-size:2rem;margin-bottom:10px;color:var(--accent)">Our Profile </h2>
    
           <div style="width:60px;height:4px;background:var(--accent);margin:0 auto"></div>
      </div>

      <div style="margin-bottom:40px">
          <h3 style="font-size:1.5rem;margin-bottom:15px;color:var(--text-main)">About Us</h3>
          <p style="font-size:1.1rem;color:var(--muted);line-height:1.8;text-align:justify">
              AAK Marriage Foundation is a Ghanaian Marriage Foundation rooted in unwavering Christian faith and values and is dedicated to nurturing and fortifying marriages through counselling, coaching, and faith-based events and committed to strengthening marriages and intimate relationships through evidence-informed counselling, accessible relationship education, and community outreach. We combine trained counsellors, culturally appropriate programmes, and digital tools to support couples at every stage from premarital preparation to recovery after crisis. Our work focuses on prevention, early intervention, and capacity building so families and communities thrive. Our reason for existence is guided by faith and compassion in every community we serve. We envision a nation where healthy, resilient marriages form the foundation of thriving communities, and aspire to be Africa’s leading marriage and family counseling foundation, empowering couples to build lasting unions that positively transform society.
          </p>
      </div>

      <div style="display:grid;grid-template-columns:repeat(auto-fit, minmax(300px, 1fr));gap:30px">
          <div style="background:rgba(255,255,255,0.03);padding:30px;border-radius:15px;border-left:4px solid var(--accent)">
              <h3 style="font-size:1.4rem;margin-bottom:15px;color:var(--text-main)">Our Vision</h3>
              <p style="font-size:1.1rem;color:var(--muted);line-height:1.6;font-style:italic">
                  “Our vision is be the trusted one-stop centre for fostering enduring love, strong marriages, and thriving families”
              </p>
          </div>
          
          <div style="background:rgba(255,255,255,0.03);padding:30px;border-radius:15px;border-left:4px solid var(--accent)">
              <h3 style="font-size:1.4rem;margin-bottom:15px;color:var(--text-main)">Our Mission</h3>
              <p style="font-size:1.1rem;color:var(--muted);line-height:1.6;font-style:italic">
                  “Our mission is to provide faith-guided, professional counseling and education that strengthens marriages, nurtures families, and builds resilient communities across Africa.”
              </p>
          </div>
      </div>
   </div>

   <!-- Best Staff -->
   <?php if($best): ?>
   <div style="margin-bottom:80px">
       <div style="text-align:center;margin-bottom:40px">
           <h2 style="font-size:2rem;margin-bottom:10px">Employee of the Month</h2>
           <div style="width:60px;height:4px;background:var(--accent);margin:0 auto"></div>
       </div>
       
       <div style="background:linear-gradient(135deg, rgba(255,255,255,0.03), rgba(255,255,255,0.01));border:1px solid var(--line);border-radius:24px;padding:40px;max-width:900px;margin:0 auto;display:flex;align-items:center;gap:40px;flex-wrap:wrap;justify-content:center">
            <div style="flex:0 0 auto;text-align:center;width:100%;max-width:300px;">
                <?php $av = !empty($best['avatar_path']) ? $best['avatar_path'] : 'assets/avatar_default.png'; ?>
                <img src="<?= e($av) ?>" style="width:200px;height:200px;border-radius:50%;object-fit:cover;border:6px solid rgba(255,215,0,0.3);box-shadow:0 10px 30px rgba(0,0,0,0.3)">
                <div style="margin-top:20px;font-size:1.5rem;font-weight:700"><?= e($best['name']) ?></div>
                <div style="color:var(--accent);font-weight:600;letter-spacing:1px;text-transform:uppercase;font-size:0.9rem;margin-top:5px"><?= e($best['job_title'] ?: 'Staff Member') ?></div>
            </div>
            <div style="flex:1;min-width:300px">
                <div style="font-size:2rem;margin-bottom:20px;color:#ffd700">★ ★ ★ ★ ★</div>
                <h3 style="margin-top:0;font-size:1.8rem;margin-bottom:20px">Awarded for Excellence</h3>
                <p style="font-size:1.1rem;line-height:1.7;color:var(--muted)">
                    <?= nl2br(e($best['bio'] ?: 'Recognized for outstanding dedication and service to the registry and our community.')) ?>
                </p>
                <div style="margin-top:20px;font-size:0.9rem;opacity:0.7">
                    Awarded by <?= e(APP_NAME) ?> Management
                </div>
            </div>
       </div>
   </div>
   <?php endif; ?>

   <!-- Team Grid -->
   <div>
       <div style="text-align:center;margin-bottom:50px">
           <h2 style="font-size:2rem;margin-bottom:10px">Meet Our Team</h2>
           <?php if($best): ?>
            <p style="color:var(--muted)">Along with our Employee of the Month, meet the rest of our dedicated staff.</p>
           <?php else: ?>
            <p style="color:var(--muted)">The people making it happen</p>
           <?php endif; ?>
       </div>
       
       <div style="display:grid;grid-template-columns:repeat(auto-fill, minmax(280px, 1fr));gap:30px">
           <?php foreach($team as $m): ?>
             <div style="background:rgba(255,255,255,0.02);border:1px solid var(--line);border-radius:20px;padding:30px;text-align:center;transition:transform 0.2s">
                 <?php $av = !empty($m['avatar_path']) ? $m['avatar_path'] : 'assets/avatar_default.png'; ?>
                 <img src="<?= e($av) ?>" style="width:120px;height:120px;border-radius:50%;object-fit:cover;margin-bottom:20px;border:3px solid var(--panel)">
                 <div style="font-size:1.2rem;font-weight:700;margin-bottom:5px"><?= e($m['name']) ?></div>
                 <div style="color:var(--accent);font-size:0.9rem;margin-bottom:15px;font-weight:500;text-transform:uppercase"><?= e($m['job_title'] ?: 'Team Member') ?></div>
                 <p style="font-size:0.95rem;color:var(--muted);line-height:1.6">
                     <?= nl2br(e($m['bio'] ?: '')) ?>
                 </p>
             </div>
           <?php endforeach; ?>
       </div>
       
       <?php if(empty($team)): ?>
          <div style="text-align:center;color:var(--muted);padding:40px;font-style:italic">
            Team members will appear here once configured in the Admin panel.
          </div>
       <?php endif; ?>
   </div>

</div>

<?php require_once __DIR__ . '/includes/public_footer.php'; ?>
