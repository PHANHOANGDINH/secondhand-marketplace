<!-- Hình robot Passi. -->
<script setup>
// Passi, the advisor's robot. "idle": bobs and blinks; "hello": also waves every few seconds (the launcher);
// "wave": waves a few times in a row (again on each switch); "thinking": the antenna light pulses and the eyes
// look up while an answer is on its way. Motion stops for people who ask for reduced motion.
defineProps({
  size: { type: Number, default: 48 },
  mood: { type: String, default: 'idle' },
  // Next to its name the robot is decoration; alone (e.g. on the launcher) it needs a label.
  label: { type: String, default: '' },
})
</script>
<template>
  <svg
    class="passi"
    :class="`mood-${mood}`"
    :width="size"
    :height="size"
    viewBox="0 0 64 64"
    :role="label ? 'img' : undefined"
    :aria-label="label || undefined"
    :aria-hidden="label ? undefined : 'true'"
    focusable="false"
    data-passi
    :data-mood="mood"
  >
    <g class="passi-body">
      <!-- feet, body and tummy heart -->
      <rect x="23" y="56" width="7" height="5" rx="2.5" class="passi-dark" />
      <rect x="34" y="56" width="7" height="5" rx="2.5" class="passi-dark" />
      <rect x="20.5" y="44" width="23" height="14.5" rx="7" class="passi-shell" />
      <path
        d="M32 55c-2.7-1.8-4.4-3.2-4.4-5a2.2 2.2 0 0 1 4.4-.7 2.2 2.2 0 0 1 4.4.7c0 1.8-1.7 3.2-4.4 5Z"
        class="passi-heart"
      />
      <rect x="10.5" y="45.5" width="11" height="5" rx="2.5" class="passi-dark passi-arm-rest" />
      <!-- antenna, ears and a big round head -->
      <line x1="32" y1="12" x2="32" y2="6.5" class="passi-antenna" stroke-width="2.5" />
      <circle cx="32" cy="5" r="3.6" class="passi-light" />
      <circle cx="9" cy="28" r="4.2" class="passi-dark" />
      <circle cx="55" cy="28" r="4.2" class="passi-dark" />
      <rect x="9.5" y="10.5" width="45" height="35" rx="17" class="passi-shell" />
      <rect x="14.5" y="16.5" width="35" height="23" rx="11.5" class="passi-face" />
      <g class="passi-eyes">
        <ellipse cx="25" cy="27.5" rx="4" ry="4.8" class="passi-eye" />
        <ellipse cx="39" cy="27.5" rx="4" ry="4.8" class="passi-eye" />
        <circle cx="26.4" cy="25.7" r="1.4" class="passi-shine" />
        <circle cx="40.4" cy="25.7" r="1.4" class="passi-shine" />
      </g>
      <ellipse cx="19.5" cy="33.5" rx="3" ry="1.9" class="passi-cheek" />
      <ellipse cx="44.5" cy="33.5" rx="3" ry="1.9" class="passi-cheek" />
      <path d="M28.5 33q3.5 3.6 7 0" class="passi-stroke" stroke-width="2" fill="none" />
      <!-- the waving arm is drawn last so it stays in front of the head when raised -->
      <rect x="42.5" y="45.5" width="11" height="5" rx="2.5" class="passi-dark passi-arm" />
    </g>
  </svg>
</template>
<style scoped>
.passi {
  flex: none;
  overflow: visible;
}
.passi-shell {
  fill: var(--bs-primary, #1f6f5c);
}
.passi-dark {
  fill: color-mix(in srgb, var(--bs-primary, #1f6f5c) 70%, #000);
}
.passi-face {
  fill: #f4fbf8;
}
.passi-eye {
  fill: #1b2a26;
}
.passi-shine {
  fill: #fff;
}
.passi-eyes {
  transform-box: fill-box;
  transform-origin: center;
  animation: passi-blink 4.2s infinite;
}
.passi-heart {
  fill: #ff8fa3;
}
.passi-cheek {
  fill: #ff9fae;
  opacity: 0.8;
}
.passi-stroke {
  stroke: #1b2a26;
  stroke-linecap: round;
}
.passi-antenna {
  stroke: color-mix(in srgb, var(--bs-primary, #1f6f5c) 70%, #000);
  stroke-linecap: round;
}
.passi-arm-rest {
  transform-box: fill-box;
  transform-origin: 100% 50%;
  transform: rotate(-20deg);
}
.passi-light {
  fill: #ffd166;
}
.passi-body {
  transform-box: fill-box;
  transform-origin: 50% 100%;
  animation: passi-bob 3s ease-in-out infinite;
}
.passi-arm {
  transform-box: fill-box;
  transform-origin: 0% 50%;
  transform: rotate(20deg);
}
.mood-wave .passi-arm {
  animation: passi-wave 0.8s ease-in-out 4;
}
.mood-hello .passi-arm {
  animation: passi-hello 5s ease-in-out infinite;
}
.mood-thinking .passi-light {
  animation: passi-pulse 0.7s ease-in-out infinite alternate;
}
.mood-thinking .passi-eyes {
  translate: 0 -2px;
}
@keyframes passi-bob {
  0%,
  100% {
    transform: translateY(0);
  }
  50% {
    transform: translateY(-1.5px);
  }
}
@keyframes passi-blink {
  0%,
  92%,
  100% {
    transform: scaleY(1);
  }
  95% {
    transform: scaleY(0.1);
  }
}
@keyframes passi-wave {
  0%,
  100% {
    transform: rotate(20deg);
  }
  25%,
  75% {
    transform: rotate(-65deg);
  }
  50% {
    transform: rotate(-35deg);
  }
}
/* two quick waves, then the arm rests until the next round */
@keyframes passi-hello {
  0%,
  40%,
  100% {
    transform: rotate(20deg);
  }
  8%,
  24% {
    transform: rotate(-65deg);
  }
  16%,
  32% {
    transform: rotate(-35deg);
  }
}
@keyframes passi-pulse {
  from {
    fill: #ffd166;
    opacity: 0.55;
  }
  to {
    fill: #ffb703;
    opacity: 1;
  }
}
@media (prefers-reduced-motion: reduce) {
  .passi-body,
  .passi-eyes,
  .passi-arm,
  .passi-light {
    animation: none !important;
  }
}
</style>
