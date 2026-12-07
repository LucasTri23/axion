(() => {
  const canvas = document.querySelector('.hero-motion');
  const motion = matchMedia('(prefers-reduced-motion: reduce)');
  if (!canvas || motion.matches || !window.IntersectionObserver) return;

  const gl = canvas.getContext('webgl', {
    alpha: true,
    antialias: false,
    depth: false,
    premultipliedAlpha: false,
    powerPreference: 'low-power',
  });
  if (!gl) return;

  const vertexSource = `
    attribute vec2 position;
    varying vec2 uv;
    void main() {
      uv = position * .5 + .5;
      gl_Position = vec4(position, 0.0, 1.0);
    }
  `;

  // LYGIA generative/random.glsl, vec2 overload with RANDOM_SINLESS.
  // https://github.com/patriciogonzalezvivo/lygia/blob/main/generative/random.glsl
  // MIT License, Copyright (c) 2014 David Hoskins.
  // Permission is hereby granted, free of charge, to any person obtaining a copy
  // of this software and associated documentation files (the "Software"), to deal
  // in the Software without restriction, including without limitation the rights
  // to use, copy, modify, merge, publish, distribute, sublicense, and/or sell
  // copies of the Software, and to permit persons to whom the Software is
  // furnished to do so, subject to the following conditions:
  // The above copyright notice and this permission notice shall be included in
  // all copies or substantial portions of the Software.
  // THE SOFTWARE IS PROVIDED "AS IS", WITHOUT WARRANTY OF ANY KIND, EXPRESS OR
  // IMPLIED, INCLUDING BUT NOT LIMITED TO THE WARRANTIES OF MERCHANTABILITY,
  // FITNESS FOR A PARTICULAR PURPOSE AND NONINFRINGEMENT. IN NO EVENT SHALL THE
  // AUTHORS OR COPYRIGHT HOLDERS BE LIABLE FOR ANY CLAIM, DAMAGES OR OTHER
  // LIABILITY, WHETHER IN AN ACTION OF CONTRACT, TORT OR OTHERWISE, ARISING FROM,
  // OUT OF OR IN CONNECTION WITH THE SOFTWARE OR THE USE OR OTHER DEALINGS IN
  // THE SOFTWARE.
  const fragmentSource = `
    precision mediump float;
    uniform float time;
    varying vec2 uv;

    float random(in vec2 st) {
      vec3 p3 = fract(vec3(st.xyx) * vec3(443.897, 441.423, .0973));
      p3 += dot(p3, p3.yzx + 33.33);
      return fract((p3.x + p3.y) * p3.z);
    }

    void main() {
      float drift = sin(uv.x * 4.0 + time * .65) * .065;
      float contour = fract((uv.y + uv.x * .36 + drift) * 16.0);
      float lines = 1.0 - smoothstep(.012, .065, abs(contour - .5));
      float edge = smoothstep(.36, .85, uv.x) * (1.0 - smoothstep(.20, .72, uv.y));
      float sweep = pow(max(0.0, sin(uv.x * 4.0 + uv.y * 3.0 - time * 1.35)), 8.0);
      vec2 field = (uv - vec2(time * .017, time * .026)) * vec2(29.0, 20.0);
      vec2 tile = floor(field);
      vec2 point = vec2(random(tile), random(tile + 7.0)) * .55 + .225;
      float spark = 1.0 - smoothstep(.025, .105, length(fract(field) - point));
      spark *= smoothstep(.5, 1.0, random(tile + 13.0)) * (.5 + .5 * sin(time * 3.0 + point.x * 24.0));
      float alpha = edge * (lines * (.20 + sweep * .48) + spark * .80 + sweep * .08);
      gl_FragColor = vec4(1.0, .53 + spark * .25, .16 + spark * .35, min(alpha, .85));
    }
  `;

  const program = gl.createProgram();
  for (const [type, source] of [[gl.VERTEX_SHADER, vertexSource], [gl.FRAGMENT_SHADER, fragmentSource]]) {
    const shader = gl.createShader(type);
    gl.shaderSource(shader, source);
    gl.compileShader(shader);
    gl.attachShader(program, shader);
    gl.deleteShader(shader);
  }
  gl.linkProgram(program);
  if (!gl.getProgramParameter(program, gl.LINK_STATUS)) {
    gl.deleteProgram(program);
    return;
  }

  gl.useProgram(program);
  const vertices = gl.createBuffer();
  gl.bindBuffer(gl.ARRAY_BUFFER, vertices);
  gl.bufferData(gl.ARRAY_BUFFER, new Float32Array([-1, -1, 3, -1, -1, 3]), gl.STATIC_DRAW);
  const position = gl.getAttribLocation(program, 'position');
  gl.enableVertexAttribArray(position);
  gl.vertexAttribPointer(position, 2, gl.FLOAT, false, 0, 0);
  const time = gl.getUniformLocation(program, 'time');

  let visible = false;
  let frame = 0;
  let lastDraw = -Infinity;
  let elapsed = 0;

  const active = () => visible && !document.hidden && !motion.matches && !gl.isContextLost();

  function draw(now) {
    frame = 0;
    if (!active()) return;
    if (now - lastDraw >= 1000 / 24 - 2) {
      const width = Math.max(1, Math.min(540, canvas.clientWidth));
      const height = Math.max(1, Math.round(canvas.clientHeight * width / Math.max(1, canvas.clientWidth)));
      if (canvas.width !== width || canvas.height !== height) {
        canvas.width = width;
        canvas.height = height;
        gl.viewport(0, 0, width, height);
      }
      elapsed += Math.min(now - lastDraw, 50) / 1000;
      lastDraw = now;
      gl.uniform1f(time, elapsed % 180);
      gl.drawArrays(gl.TRIANGLES, 0, 3);
    }
    frame = requestAnimationFrame(draw);
  }

  function sync() {
    if (active() && !frame) frame = requestAnimationFrame(draw);
    if (!active() && frame) {
      cancelAnimationFrame(frame);
      frame = 0;
    }
  }

  new IntersectionObserver(([entry]) => {
    visible = entry.isIntersecting;
    sync();
  }).observe(canvas);
  document.addEventListener('visibilitychange', sync);
  motion.addEventListener('change', sync);
  canvas.addEventListener('webglcontextlost', sync);
})();
