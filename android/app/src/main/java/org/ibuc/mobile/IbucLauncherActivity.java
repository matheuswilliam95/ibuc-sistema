package org.ibuc.mobile;

import android.net.Uri;

import com.google.androidbrowserhelper.trusted.LauncherActivity;

public final class IbucLauncherActivity extends LauncherActivity {
    @Override
    protected Uri getLaunchingUrl() {
        Uri start = Uri.parse(getString(R.string.launch_url));
        Uri link = getIntent().getData();
        if (link == null || link.getUserInfo() != null
                || !start.getScheme().equalsIgnoreCase(link.getScheme())
                || !start.getHost().equalsIgnoreCase(link.getHost())
                || port(start) != port(link)) {
            return start;
        }

        return link;
    }

    private int port(Uri uri) {
        if (uri.getPort() != -1) {
            return uri.getPort();
        }

        return "https".equalsIgnoreCase(uri.getScheme()) ? 443 : 80;
    }
}
