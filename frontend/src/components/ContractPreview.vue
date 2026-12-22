<template>
  <article class="contract" :lang="content.locale">
    <h2>{{ content.title }}</h2>
    <div class="reference">{{ content.number }} · {{ content.reference }}</div>
    <p class="notice"><b>{{ content.status }}</b><br>{{ content.warning }}</p>
    <section v-for="section in content.sections" :key="section.title">
      <h3>{{ section.title }}</h3>
      <div v-if="section.parties" class="pair">
        <div v-for="[role, name, details] in section.parties" :key="role" class="party">
          <h4>{{ role }}</h4>
          <strong>{{ name }}</strong>
          <div v-for="[label, value] in details" :key="label">{{ label }} · {{ value }}</div>
        </div>
      </div>
      <dl v-if="section.fields">
        <div v-for="[label, value] in section.fields" :key="label">
          <dt>{{ label }}</dt>
          <dd>{{ value }}</dd>
        </div>
      </dl>
      <table v-if="section.comparison" class="comparison-table">
        <thead><tr><th>Pozīcija</th><th>Pirms nomas</th><th>Atdodot</th></tr></thead>
        <tbody>
          <tr v-for="[name, before, after] in section.comparison" :key="name + before + after">
            <th scope="row">{{ name }}</th><td>{{ before }}</td><td>{{ after }}</td>
          </tr>
        </tbody>
      </table>
      <table v-if="section.rows">
        <tbody>
          <tr v-for="[label, value] in section.rows" :key="label">
            <th scope="row">{{ label }}</th>
            <td>{{ value }}</td>
          </tr>
        </tbody>
      </table>
      <p v-for="text in section.paragraphs" :key="text">{{ text }}</p>
      <p v-if="section.note" class="terms"><b>{{ section.note[0] }}</b><br>{{ section.note[1] }}</p>
      <div v-if="section.signatures" class="pair">
        <div v-for="role in section.signatures" :key="role" class="signature">{{ role }}</div>
      </div>
    </section>
  </article>
</template>
<script setup>
  defineProps({ content: { type: Object, required: true } })
</script>
<style scoped>
.contract { overflow-wrap: anywhere; font-size: .96rem; color: var(--er-text); line-height: 1.65; }
h2 { font-size: clamp(1.2rem, 3vw, 1.6rem); line-height: 1.25; }
h3 { margin: 1.4em 0 .45em; font-size: 1.1rem; line-height: 1.35; }
h3, h4 { color: var(--er-primary-strong); }
p, .reference { margin-top: .55rem; }
.reference, dt { color: var(--er-text-muted); }
.notice, .party { padding: .8rem; border-radius: var(--er-radius-md); background: var(--er-bg-soft); }
.notice { border-inline-start: 3px solid rgb(var(--v-theme-warning)); }
.reference, .party, .notice, .terms { font-size: .88rem; }
.terms { border-inline-start: 3px solid var(--er-stroke); padding-inline-start: .8rem; white-space: pre-line; }
.pair { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 235px), 1fr)); gap: .75rem; }
.signature { border-top: 1px solid var(--er-text-muted); margin-top: 2rem; }
dl > div { display: flex; gap: 0 .8rem; flex-wrap: wrap; justify-content: space-between; }
dd { font-weight: 700; }
table { width: 100%; font-size: .88rem; border-collapse: collapse; }
td, th { text-align: left; padding: .5rem; border-bottom: 1px solid var(--er-stroke); font-weight: 500; }
td { text-align: right; white-space: nowrap; }
.comparison-table { table-layout:fixed; }
.comparison-table td, .comparison-table th { text-align:left; white-space:pre-line; padding:.4rem .25rem; vertical-align:top; }
tr:last-child > * { background: var(--er-primary-soft); font-weight: 800; }
</style>
