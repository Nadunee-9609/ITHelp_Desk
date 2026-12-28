// assets/js/charts.js — Lightweight HTML5 Canvas Charts (Pure Vanilla JS, No Frameworks)
(function (global) {
  "use strict";

  const chartRegistry = [];
  let resizeTimer = null;

  function setupCanvas(canvas) {
    const parent = canvas.parentElement;
    const width = Math.max(240, parent ? parent.clientWidth : 400);
    const height = Math.max(180, parent ? parent.clientHeight : 260);
    const dpr = global.devicePixelRatio || 1;

    canvas.width = Math.floor(width * dpr);
    canvas.height = Math.floor(height * dpr);
    canvas.style.width = width + "px";
    canvas.style.height = height + "px";

    const ctx = canvas.getContext("2d");
    ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
    ctx.clearRect(0, 0, width, height);
    return { ctx, width, height };
  }

  function niceMax(val) {
    if (val <= 0) return 5;
    if (val <= 5) return 5;
    const mag = Math.pow(10, Math.floor(Math.log10(val)));
    const norm = val / mag;
    if (norm <= 1.5) return Math.ceil(1.5 * mag);
    if (norm <= 2) return 2 * mag;
    if (norm <= 5) return 5 * mag;
    return 10 * mag;
  }

  function drawRoundedTopBar(ctx, x, y, w, h, r) {
    if (h <= 0) return;
    const radius = Math.min(r, w / 2, h);
    ctx.beginPath();
    ctx.moveTo(x, y + h);
    ctx.lineTo(x, y + radius);
    ctx.quadraticCurveTo(x, y, x + radius, y);
    ctx.lineTo(x + w - radius, y);
    ctx.quadraticCurveTo(x + w, y, x + w, y + radius);
    ctx.lineTo(x + w, y + h);
    ctx.closePath();
    ctx.fill();
  }

  function truncateLabel(ctx, text, maxWidth) {
    const str = String(text ?? "");
    if (ctx.measureText(str).width <= maxWidth) return str;
    let out = str;
    while (out.length > 1 && ctx.measureText(out + "…").width > maxWidth) {
      out = out.slice(0, -1);
    }
    return out + "…";
  }

  function drawBarChart(canvasId, config) {
    const canvas = document.getElementById(canvasId);
    if (!canvas) return;

    const render = () => {
      const { ctx, width, height } = setupCanvas(canvas);
      const labels = config.labels || [];
      const datasets = config.datasets || [];
      if (!labels.length || !datasets.length) return;

      const showLegend = datasets.length > 1;
      const pad = { top: showLegend ? 36 : 18, right: 16, bottom: 38, left: 36 };
      const plotW = width - pad.left - pad.right;
      const plotH = height - pad.top - pad.bottom;

      let rawMax = 0;
      datasets.forEach(ds => {
        (ds.data || []).forEach(v => {
          if (Number(v) > rawMax) rawMax = Number(v);
        });
      });
      const yMax = niceMax(rawMax);
      const steps = 4;

      if (showLegend) {
        ctx.font = "600 11px Inter, system-ui, sans-serif";
        let lx = pad.left;
        datasets.forEach(ds => {
          ctx.fillStyle = ds.color || "#3b82f6";
          ctx.fillRect(lx, 10, 12, 12);
          ctx.fillStyle = "#475569";
          ctx.textAlign = "left";
          ctx.textBaseline = "middle";
          ctx.fillText(ds.label || "", lx + 17, 16);
          lx += ctx.measureText(ds.label || "").width + 34;
        });
      }

      // Grid lines & Y-axis labels
      ctx.font = "11px Inter, system-ui, sans-serif";
      ctx.textAlign = "right";
      ctx.textBaseline = "middle";
      for (let i = 0; i <= steps; i++) {
        const y = pad.top + plotH - (plotH * i) / steps;
        const val = Math.round((yMax * i) / steps);
        ctx.strokeStyle = "#e2e8f0";
        ctx.lineWidth = 1;
        ctx.beginPath();
        ctx.moveTo(pad.left, y);
        ctx.lineTo(width - pad.right, y);
        ctx.stroke();

        ctx.fillStyle = "#64748b";
        ctx.fillText(String(val), pad.left - 8, y);
      }

      // Bars
      const groupW = plotW / labels.length;
      const seriesCount = datasets.length;
      const maxBarW = seriesCount > 1 ? 18 : 30;
      const barGap = 4;
      const barW = Math.min(maxBarW, Math.max(8, (groupW * 0.65 - (seriesCount - 1) * barGap) / seriesCount));
      const totalGroupBarsW = seriesCount * barW + (seriesCount - 1) * barGap;

      labels.forEach((lbl, idx) => {
        const groupStart = pad.left + idx * groupW + (groupW - totalGroupBarsW) / 2;

        datasets.forEach((ds, sIdx) => {
          const val = Math.max(0, Number((ds.data || [])[idx] || 0));
          const barH = (val / yMax) * plotH;
          const x = groupStart + sIdx * (barW + barGap);
          const y = pad.top + plotH - barH;

          ctx.fillStyle = ds.color || "#3b82f6";
          drawRoundedTopBar(ctx, x, y, barW, barH, 5);

          if (val > 0) {
            ctx.fillStyle = "#475569";
            ctx.font = "600 10px Inter, system-ui, sans-serif";
            ctx.textAlign = "center";
            ctx.textBaseline = "bottom";
            ctx.fillText(String(val), x + barW / 2, Math.max(pad.top + 10, y - 3));
          }
        });

        ctx.fillStyle = "#64748b";
        ctx.font = "11px Inter, system-ui, sans-serif";
        ctx.textAlign = "center";
        ctx.textBaseline = "top";
        const shortLabel = truncateLabel(ctx, lbl, Math.max(24, groupW - 6));
        ctx.fillText(shortLabel, pad.left + idx * groupW + groupW / 2, pad.top + plotH + 10);
      });
    };

    render();
    chartRegistry.push(render);
  }

  function drawDoughnutChart(canvasId, config) {
    const canvas = document.getElementById(canvasId);
    if (!canvas) return;

    const render = () => {
      const { ctx, width, height } = setupCanvas(canvas);
      const labels = config.labels || [];
      const values = (config.data || []).map(v => Math.max(0, Number(v || 0)));
      const colors = config.colors || ["#ef4444", "#f59e0b", "#10b981"];
      const total = values.reduce((sum, v) => sum + v, 0);

      const legendH = 38;
      const availH = Math.max(120, height - legendH);
      const cx = width / 2;
      const cy = availH / 2;
      const outerR = Math.max(40, Math.min(width, availH) * 0.42);
      const innerR = outerR * 0.64;

      if (total === 0) {
        ctx.beginPath();
        ctx.arc(cx, cy, outerR, 0, Math.PI * 2);
        ctx.arc(cx, cy, innerR, 0, Math.PI * 2, true);
        ctx.fillStyle = "#e2e8f0";
        ctx.fill();
      } else {
        let startAngle = -Math.PI / 2;
        values.forEach((val, idx) => {
          if (val <= 0) return;
          const sliceAngle = (val / total) * Math.PI * 2;
          ctx.beginPath();
          ctx.arc(cx, cy, outerR, startAngle, startAngle + sliceAngle);
          ctx.arc(cx, cy, innerR, startAngle + sliceAngle, startAngle, true);
          ctx.closePath();
          ctx.fillStyle = colors[idx % colors.length];
          ctx.fill();
          if (values.filter(v => v > 0).length > 1) {
            ctx.strokeStyle = "#ffffff";
            ctx.lineWidth = 2;
            ctx.stroke();
          }
          startAngle += sliceAngle;
        });
      }

      // Center total label
      ctx.fillStyle = "#0f172a";
      ctx.font = "700 20px Inter, system-ui, sans-serif";
      ctx.textAlign = "center";
      ctx.textBaseline = "middle";
      ctx.fillText(String(total), cx, cy - 6);
      ctx.fillStyle = "#64748b";
      ctx.font = "11px Inter, system-ui, sans-serif";
      ctx.fillText("Total", cx, cy + 12);

      // Centered bottom legend
      ctx.font = "600 11px Inter, system-ui, sans-serif";
      const items = labels.map((lbl, idx) => `${lbl} (${values[idx] || 0})`);
      const itemWidths = items.map(txt => ctx.measureText(txt).width + 26);
      const totalLegendW = itemWidths.reduce((s, w) => s + w, 0);
      let lx = Math.max(10, (width - totalLegendW) / 2);
      const ly = height - 16;

      items.forEach((txt, idx) => {
        ctx.fillStyle = colors[idx % colors.length];
        ctx.beginPath();
        ctx.arc(lx + 5, ly, 5, 0, Math.PI * 2);
        ctx.fill();

        ctx.fillStyle = "#475569";
        ctx.textAlign = "left";
        ctx.textBaseline = "middle";
        ctx.fillText(txt, lx + 15, ly);
        lx += itemWidths[idx];
      });
    };

    render();
    chartRegistry.push(render);
  }

  function drawLineChart(canvasId, config) {
    const canvas = document.getElementById(canvasId);
    if (!canvas) return;

    const render = () => {
      const { ctx, width, height } = setupCanvas(canvas);
      const labels = config.labels || [];
      const values = (config.data || []).map(v => Math.max(0, Number(v || 0)));
      const lineColor = config.color || "#2563eb";
      if (!labels.length) return;

      const pad = { top: 20, right: 20, bottom: 34, left: 36 };
      const plotW = width - pad.left - pad.right;
      const plotH = height - pad.top - pad.bottom;
      const yMax = niceMax(Math.max(...values, 0));
      const steps = 4;

      // Grid lines & Y ticks
      ctx.font = "11px Inter, system-ui, sans-serif";
      ctx.textAlign = "right";
      ctx.textBaseline = "middle";
      for (let i = 0; i <= steps; i++) {
        const y = pad.top + plotH - (plotH * i) / steps;
        const val = Math.round((yMax * i) / steps);
        ctx.strokeStyle = "#e2e8f0";
        ctx.lineWidth = 1;
        ctx.beginPath();
        ctx.moveTo(pad.left, y);
        ctx.lineTo(width - pad.right, y);
        ctx.stroke();

        ctx.fillStyle = "#64748b";
        ctx.fillText(String(val), pad.left - 8, y);
      }

      const stepX = labels.length > 1 ? plotW / (labels.length - 1) : 0;
      const points = labels.map((_, idx) => ({
        x: labels.length > 1 ? pad.left + idx * stepX : pad.left + plotW / 2,
        y: pad.top + plotH - (values[idx] / yMax) * plotH
      }));

      // Area fill
      const gradient = ctx.createLinearGradient(0, pad.top, 0, pad.top + plotH);
      gradient.addColorStop(0, "rgba(37, 99, 235, 0.28)");
      gradient.addColorStop(1, "rgba(37, 99, 235, 0.0)");

      ctx.beginPath();
      ctx.moveTo(points[0].x, pad.top + plotH);
      points.forEach(p => ctx.lineTo(p.x, p.y));
      ctx.lineTo(points[points.length - 1].x, pad.top + plotH);
      ctx.closePath();
      ctx.fillStyle = gradient;
      ctx.fill();

      // Line stroke
      ctx.beginPath();
      points.forEach((p, idx) => (idx === 0 ? ctx.moveTo(p.x, p.y) : ctx.lineTo(p.x, p.y)));
      ctx.strokeStyle = lineColor;
      ctx.lineWidth = 2.5;
      ctx.lineJoin = "round";
      ctx.stroke();

      // Points & X-axis labels
      points.forEach((p, idx) => {
        ctx.beginPath();
        ctx.arc(p.x, p.y, 4.5, 0, Math.PI * 2);
        ctx.fillStyle = lineColor;
        ctx.fill();
        ctx.strokeStyle = "#ffffff";
        ctx.lineWidth = 2;
        ctx.stroke();

        ctx.fillStyle = "#64748b";
        ctx.font = "11px Inter, system-ui, sans-serif";
        ctx.textAlign = "center";
        ctx.textBaseline = "top";
        ctx.fillText(String(labels[idx]), p.x, pad.top + plotH + 10);
      });
    };

    render();
    chartRegistry.push(render);
  }

  global.addEventListener("resize", () => {
    clearTimeout(resizeTimer);
    resizeTimer = setTimeout(() => chartRegistry.forEach(fn => fn()), 120);
  });

  global.HelpDeskCharts = {
    drawBarChart,
    drawDoughnutChart,
    drawLineChart
  };
})(window);
