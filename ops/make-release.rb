# Runs on the trusted build host, not on a reader's server.
require "yaml"
require "json"
require "fileutils"
require "digest"

refs = File.expand_path(ARGV.fetch(0))
target = File.expand_path(ARGV.fetch(1))
version = File.read("VERSION").strip
abort "Not a candidate" unless version.match?(/\A1\.0\.0-(beta|rc)\.[1-9]\d*\z/)
revision = File.read(File.join(refs, "REVISION")).strip
abort "Revision mismatch" unless revision == ENV.fetch("GITHUB_SHA")
images = File.readlines(File.join(refs, "images.lock"), chomp: true).map(&:split).to_h
abort "Wrong service list" unless images.keys.sort == %w[admin builder database gateway]

bundle = File.join(target, "googol-blog-" + version)
Dir.mkdir(bundle)
%w[compose.yaml compose.mariadb.yaml].each do |name|
  config = YAML.safe_load(File.read(name))
  config.fetch("services").each do |service, spec|
    next unless spec.delete("build") || spec["image"]
    ref = images.fetch(service)
    expected = service == "database" ? "mariadb:11.4" : "ghcr.io/googolwork/googol-blog-#{service}"
    abort "Unpinned reference" unless ref.match?(/\A#{Regexp.escape(expected)}@sha256:[0-9a-f]{64}\z/)
    spec["image"] = ref
  end
  File.write(File.join(bundle, name), YAML.dump(config))
end
%w[REVISION images.lock].each { |f| FileUtils.cp(File.join(refs, f), bundle) }
%w[VERSION .env.example LICENSE SECURITY.md CHANGELOG.md THIRD_PARTY_NOTICES.md].each { |f| FileUtils.cp(f, bundle) }
Dir.mkdir(File.join(bundle, "ops"))
%w[blogctl.sh vault.sh upgrade.sh distribution.sh inventory.php].each { |f| FileUtils.cp("ops/" + f, File.join(bundle, "ops")) }
File.write(File.join(bundle, "README.md"), File.read("docs/install.md").gsub(/\]\(([a-z-]+\.md)\)/, '](docs/\1)'))
Dir.mkdir(File.join(bundle, "docs"))
%w[recovery.md upgrade.md trial.md content.md compatibility.md].each { |f| FileUtils.cp("docs/" + f, File.join(bundle, "docs")) }
recovery = File.join(bundle, "docs/recovery.md")
File.write(recovery, File.read(recovery).gsub("](../.github/", "](https://github.com/Googolwork/googol-blog/blob/#{revision}/.github/"))
FileUtils.cp_r("docs/licenses", File.join(bundle, "docs"))
FileUtils.cp("apps/frontend/LICENSE", File.join(bundle, "docs/licenses/astro-paper.txt"))
# Check links from the extracted package, where repository-only paths do not exist.
Dir.glob(File.join(bundle, "**/*.md")).each do |path|
  File.read(path).scan(/\]\(([^)\s]+)\)/).flatten.each do |url|
    next if url.start_with?("https://", "http://", "mailto:", "#")
    local = File.expand_path(url.split("#").first, File.dirname(path))
    abort "Invalid package link in #{path}: #{url}" unless local.start_with?(bundle + "/") && File.file?(local)
  end
end
composer = JSON.parse(File.read("apps/admin/composer.lock"))
node = JSON.parse(File.read("apps/frontend/package-lock.json")).fetch("packages")
dependencies = {
  "composer" => (composer.fetch("packages") + composer.fetch("packages-dev")).map { |row| row.slice("name", "version", "license") },
  "npm" => node.reject { |name, _| name.empty? }.map { |name, row| row.slice("version", "license").merge("name" => name.split("node_modules/").last) }
}
File.write(File.join(bundle, "dependencies.json"), JSON.pretty_generate(dependencies) + "\n")
Dir.chdir(target) do
  archive = File.basename(bundle) + ".tar.gz"
  epoch = ENV.fetch("SOURCE_DATE_EPOCH")
  system("tar", "--sort=name", "--owner=0", "--group=0", "--numeric-owner", "--mtime=@#{epoch}", "-czf", archive, File.basename(bundle), exception: true)
  File.write("SHA256SUMS", Digest::SHA256.file(archive).hexdigest + "  " + archive + "\n")
end
