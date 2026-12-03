// COA uploads on the admin vendor page and on the vendor's coupon page.
// Both post to App\Support\CoaUpload, which sends its cap as coaMaxKb.
// nginx refuses request bodies over 5 MB with its own error page before
// Laravel runs, so the pages check files as they are picked, with the same
// words as the server. A PDF's first-page picture counts toward the cap.

// 4608 -> 4.5
export function kbToMb(kb) {
  return Math.round(kb / 102.4) / 10
}

// Errors for useForm's setError(), or null when the files fit.
export function coaSizeErrors(file, thumbnail, maxKb) {
  const max = maxKb * 1024
  const mb = kbToMb(maxKb)
  if (file && file.size > max) {
    return { file: `The COA file can be up to ${mb} MB.` }
  }
  if (file && thumbnail && file.size + thumbnail.size > max) {
    return { thumbnail: `The PDF and its first-page picture can be up to ${mb} MB together. Use a smaller picture, or leave it out.` }
  }
  return null
}
