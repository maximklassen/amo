// SVG-Illustration: Kleingarten-Szene mit Animation

export default function HeroIllustration() {
  return (
    <svg
      viewBox="0 0 520 380"
      xmlns="http://www.w3.org/2000/svg"
      className="hero-svg"
      aria-hidden="true"
    >
      <defs>
        <style>{`
          .hero-svg { width: 100%; height: 100%; }

          /* Wolken-Animation */
          @keyframes cloudFloat {
            0%, 100% { transform: translateX(0); }
            50%       { transform: translateX(12px); }
          }

          /* Blatt-Wiegen */
          @keyframes leafSway {
            0%, 100% { transform: rotate(-3deg); }
            50%       { transform: rotate(3deg); }
          }

          /* Baum-Wiegen */
          @keyframes treeSway {
            0%, 100% { transform-origin: bottom center; transform: rotate(-1deg); }
            50%       { transform-origin: bottom center; transform: rotate(1deg); }
          }

          /* Sanftes Pulsieren */
          @keyframes pulse {
            0%, 100% { opacity: 0.7; }
            50%       { opacity: 1; }
          }

          .cloud-1 { animation: cloudFloat 6s ease-in-out infinite; }
          .cloud-2 { animation: cloudFloat 8s ease-in-out infinite 1s; }
          .tree-1  { animation: treeSway 4s ease-in-out infinite; }
          .tree-2  { animation: treeSway 5s ease-in-out infinite 0.5s; }
          .tree-3  { animation: treeSway 4.5s ease-in-out infinite 1s; }
          .leaf-1  { animation: leafSway 3s ease-in-out infinite; }
          .leaf-2  { animation: leafSway 3.5s ease-in-out infinite 0.5s; }
          .sun     { animation: pulse 4s ease-in-out infinite; }
        `}</style>
      </defs>

      {/* Himmel-Hintergrund */}
      <rect width="520" height="380" fill="none" />

      {/* Sonne */}
      <circle className="sun" cx="420" cy="60" r="36" fill="rgba(255,220,80,0.25)" />
      <circle cx="420" cy="60" r="24" fill="rgba(255,220,80,0.4)" />

      {/* Wolken */}
      <g className="cloud-1" opacity="0.6">
        <ellipse cx="100" cy="70" rx="40" ry="18" fill="white" />
        <ellipse cx="125" cy="62" rx="28" ry="20" fill="white" />
        <ellipse cx="75"  cy="65" rx="22" ry="15" fill="white" />
      </g>
      <g className="cloud-2" opacity="0.5">
        <ellipse cx="310" cy="45" rx="32" ry="14" fill="white" />
        <ellipse cx="330" cy="38" rx="22" ry="16" fill="white" />
        <ellipse cx="290" cy="42" rx="18" ry="12" fill="white" />
      </g>

      {/* Hügel Hintergrund */}
      <ellipse cx="260" cy="310" rx="320" ry="120" fill="rgba(64,145,108,0.15)" />
      <ellipse cx="80"  cy="320" rx="160" ry="90"  fill="rgba(64,145,108,0.12)" />
      <ellipse cx="440" cy="325" rx="140" ry="80"  fill="rgba(64,145,108,0.12)" />

      {/* Boden */}
      <ellipse cx="260" cy="350" rx="280" ry="50" fill="rgba(45,106,79,0.2)" />

      {/* ── Gartenhaus links ── */}
      <g transform="translate(60, 220)">
        {/* Fundament */}
        <rect x="0" y="70" width="80" height="8" rx="2" fill="rgba(45,106,79,0.3)" />
        {/* Wände */}
        <rect x="5" y="35" width="70" height="40" rx="3" fill="rgba(255,255,255,0.9)" />
        {/* Tür */}
        <rect x="30" y="52" width="20" height="23" rx="2" fill="rgba(45,106,79,0.6)" />
        <circle cx="47" cy="64" r="2" fill="rgba(255,255,255,0.8)" />
        {/* Fenster */}
        <rect x="10" y="43" width="16" height="14" rx="2" fill="rgba(82,183,136,0.4)" />
        <line x1="18" y1="43" x2="18" y2="57" stroke="rgba(255,255,255,0.6)" strokeWidth="1" />
        <line x1="10" y1="50" x2="26" y2="50" stroke="rgba(255,255,255,0.6)" strokeWidth="1" />
        {/* Dach */}
        <polygon points="0,38 40,5 80,38" fill="rgba(45,106,79,0.8)" />
        <polygon points="2,38 40,7 78,38" fill="rgba(64,145,108,0.9)" />
        {/* Schornstein */}
        <rect x="52" y="10" width="10" height="18" rx="1" fill="rgba(45,106,79,0.7)" />
      </g>

      {/* ── Großes Gartenhaus Mitte ── */}
      <g transform="translate(185, 185)">
        {/* Fundament */}
        <rect x="0" y="90" width="110" height="10" rx="2" fill="rgba(45,106,79,0.3)" />
        {/* Wände */}
        <rect x="5" y="45" width="100" height="52" rx="3" fill="rgba(255,255,255,0.95)" />
        {/* Tür */}
        <rect x="42" y="65" width="26" height="32" rx="2" fill="rgba(45,106,79,0.7)" />
        <circle cx="65" cy="81" r="2.5" fill="rgba(255,220,80,0.9)" />
        {/* Fenster links */}
        <rect x="12" y="55" width="22" height="18" rx="2" fill="rgba(82,183,136,0.35)" />
        <line x1="23" y1="55" x2="23" y2="73" stroke="rgba(255,255,255,0.7)" strokeWidth="1.5" />
        <line x1="12" y1="64" x2="34" y2="64" stroke="rgba(255,255,255,0.7)" strokeWidth="1.5" />
        {/* Fenster rechts */}
        <rect x="76" y="55" width="22" height="18" rx="2" fill="rgba(82,183,136,0.35)" />
        <line x1="87" y1="55" x2="87" y2="73" stroke="rgba(255,255,255,0.7)" strokeWidth="1.5" />
        <line x1="76" y1="64" x2="98" y2="64" stroke="rgba(255,255,255,0.7)" strokeWidth="1.5" />
        {/* Dach */}
        <polygon points="-5,48 55,5 115,48" fill="rgba(27,67,50,0.85)" />
        <polygon points="-2,48 55,8 112,48" fill="rgba(45,106,79,0.95)" />
        {/* Dachfenster */}
        <polygon points="42,25 55,12 68,25" fill="rgba(82,183,136,0.5)" />
        {/* Schornstein */}
        <rect x="70" y="10" width="12" height="22" rx="1" fill="rgba(27,67,50,0.8)" />
        {/* Rauch */}
        <ellipse cx="76" cy="6"  rx="5" ry="4"  fill="rgba(255,255,255,0.3)" />
        <ellipse cx="79" cy="1"  rx="4" ry="3"  fill="rgba(255,255,255,0.2)" />
      </g>

      {/* ── Gartenhaus rechts ── */}
      <g transform="translate(375, 230)">
        <rect x="0" y="62" width="72" height="8" rx="2" fill="rgba(45,106,79,0.3)" />
        <rect x="4" y="30" width="64" height="38" rx="3" fill="rgba(255,255,255,0.88)" />
        <rect x="26" y="48" width="20" height="20" rx="2" fill="rgba(45,106,79,0.6)" />
        <circle cx="43" cy="58" r="2" fill="rgba(255,255,255,0.8)" />
        <rect x="8"  cy="38" width="14" height="12" rx="2" fill="rgba(82,183,136,0.35)" />
        <polygon points="0,33 36,4 72,33" fill="rgba(45,106,79,0.8)" />
        <polygon points="2,33 36,6 70,33" fill="rgba(64,145,108,0.9)" />
        <rect x="46" y="8" width="9" height="15" rx="1" fill="rgba(45,106,79,0.7)" />
      </g>

      {/* ── Bäume ── */}

      {/* Baum links */}
      <g className="tree-1" transform="translate(30, 200)">
        <rect x="10" y="55" width="8" height="30" rx="2" fill="rgba(101,67,33,0.6)" />
        <ellipse cx="14" cy="40" rx="20" ry="25" fill="rgba(45,106,79,0.7)" />
        <ellipse cx="14" cy="32" rx="15" ry="18" fill="rgba(64,145,108,0.8)" />
      </g>

      {/* Baum rechts vorne */}
      <g className="tree-2" transform="translate(440, 195)">
        <rect x="10" y="60" width="9" height="35" rx="2" fill="rgba(101,67,33,0.6)" />
        <ellipse cx="14" cy="44" rx="22" ry="28" fill="rgba(45,106,79,0.7)" />
        <ellipse cx="14" cy="35" rx="16" ry="20" fill="rgba(64,145,108,0.8)" />
      </g>

      {/* Kleiner Baum Mitte rechts */}
      <g className="tree-3" transform="translate(155, 225)">
        <rect x="6" y="38" width="6" height="22" rx="1.5" fill="rgba(101,67,33,0.5)" />
        <ellipse cx="9" cy="27" rx="14" ry="18" fill="rgba(45,106,79,0.65)" />
        <ellipse cx="9" cy="20" rx="10" ry="12" fill="rgba(82,183,136,0.75)" />
      </g>

      {/* ── Blumen und Pflanzen ── */}

      {/* Blume 1 */}
      <g className="leaf-1" transform="translate(145, 295)">
        <rect x="3" y="10" width="3" height="15" fill="rgba(45,106,79,0.6)" />
        <circle cx="4.5" cy="8"  r="6"  fill="rgba(255,150,100,0.7)" />
        <circle cx="4.5" cy="8"  r="3"  fill="rgba(255,220,80,0.8)" />
      </g>

      {/* Blume 2 */}
      <g className="leaf-2" transform="translate(360, 290)">
        <rect x="3" y="10" width="3" height="18" fill="rgba(45,106,79,0.6)" />
        <circle cx="4.5" cy="8"  r="7"  fill="rgba(200,100,200,0.6)" />
        <circle cx="4.5" cy="8"  r="3"  fill="rgba(255,220,80,0.8)" />
      </g>

      {/* Büsche */}
      <ellipse cx="170" cy="308" rx="18" ry="12" fill="rgba(82,183,136,0.5)" />
      <ellipse cx="350" cy="312" rx="22" ry="14" fill="rgba(64,145,108,0.45)" />
      <ellipse cx="260" cy="318" rx="16" ry="10" fill="rgba(82,183,136,0.4)" />

      {/* ── Zaunpfähle ── */}
      {[20, 60, 100, 140, 380, 420, 460, 500].map((x, i) => (
        <g key={i} transform={`translate(${x}, 300)`}>
          <rect x="0" y="0" width="6" height="30" rx="1" fill="rgba(255,255,255,0.4)" />
          <polygon points="0,0 3,-6 6,0" fill="rgba(255,255,255,0.4)" />
        </g>
      ))}
      {/* Querlatten */}
      <rect x="20"  y="308" width="130" height="3" rx="1" fill="rgba(255,255,255,0.3)" />
      <rect x="20"  y="318" width="130" height="3" rx="1" fill="rgba(255,255,255,0.3)" />
      <rect x="380" y="308" width="126" height="3" rx="1" fill="rgba(255,255,255,0.3)" />
      <rect x="380" y="318" width="126" height="3" rx="1" fill="rgba(255,255,255,0.3)" />

      {/* ── Vordergrund Gras ── */}
      <ellipse cx="260" cy="360" rx="300" ry="40" fill="rgba(45,106,79,0.25)" />

    </svg>
  );
}